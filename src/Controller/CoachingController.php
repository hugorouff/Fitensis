<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\{CoachCalendar, GymStore, Nutrition, PerformanceStats};
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

final class CoachingController extends AbstractController
{
    public function __construct(private GymStore $store, private Nutrition $nutrition)
    {
    }

    private const GOALS = [
        'muscle' => 'Prise de masse musculaire',
        'weight' => 'Perte de poids',
        'strength' => 'Renforcement musculaire',
        'power' => 'Amélioration de la force',
        'cardio' => 'Endurance et cardio',
        'mobility' => 'Mobilité et souplesse',
        'learning' => 'Apprentissage des exercices',
    ];

    private const LEVELS = [
        'beginner' => 'Débutant',
        'intermediate' => 'Intermédiaire',
        'advanced' => 'Confirmé',
    ];

    private function muscleSelection(Request $request, string $field): array
    {
        $values = $request->request->all($field);
        $catalog = $this->nutrition->catalog('MUSCLE_LABELS');
        foreach ($values as $value) {
            if (!is_string($value) || !isset($catalog[$value])) {
                throw new \InvalidArgumentException('Groupe musculaire invalide.');
            }
        }
        return array_values(array_unique($values));
    }

    private function preferences(Request $request): array
    {
        $groups = $this->muscleSelection($request, 'requested_muscles');
        $goal = $request->request->getString('goal');
        $level = $request->request->getString('sport_level');
        $notes = trim($request->request->getString('member_notes'));
        if (!$groups || !isset(self::GOALS[$goal], self::LEVELS[$level]) || mb_strlen($notes) > 2000) {
            throw new \InvalidArgumentException('Choisis les muscles, ton objectif et ton niveau. Les consignes sont limitées à 2000 caractères.');
        }
        return [
            'requested_muscles' => json_encode($groups, JSON_THROW_ON_ERROR),
            'goal' => $goal,
            'sport_level' => $level,
            'member_notes' => $notes,
        ];
    }

    private function muscleIds(?string $json): array
    {
        $values = json_decode($json ?? '[]', true);
        return is_array($values) ? array_values(array_intersect($values, array_keys($this->nutrition->catalog('MUSCLE_LABELS')))) : [];
    }

    private function preferenceView(array $row): array
    {
        $ids = $this->muscleIds($row['requested_muscles'] ?? null);
        $catalog = $this->nutrition->catalog('MUSCLE_LABELS');
        return [
            'requested_ids' => $ids,
            'requested_labels' => array_map(fn (string $id) => $catalog[$id], $ids),
            'goal_label' => self::GOALS[$row['goal'] ?? ''] ?? '',
            'level_label' => self::LEVELS[$row['sport_level'] ?? ''] ?? '',
        ] + $row;
    }

    private function groupView(array $row): array
    {
        $catalog = $this->nutrition->catalog('MUSCLE_LABELS');
        $row['group_labels'] = array_map(fn (string $id) => $catalog[$id], $this->muscleIds($row['group_muscles'] ?? null));
        return $row;
    }

    private function preferenceOptions(): array
    {
        return ['bookingMuscles' => $this->nutrition->catalog('MUSCLE_LABELS'), 'bookingGoals' => self::GOALS, 'bookingLevels' => self::LEVELS];
    }

    private function role(string $role): int
    {
        $u = $this->store->user();
        if (!$u || !in_array($u['role'], [$role], true)) throw $this->createAccessDeniedException();
        return (int)$u['id'];
    }

    private function requireCoachClient(Connection $db, int $coach, int $member): void
    {
        if (!$db->fetchOne("SELECT 1 FROM coach_clients c JOIN users u ON u.id=c.coach_id AND u.active=1 AND u.role='coach' WHERE c.coach_id=? AND c.member_id=?", [$coach, $member])) {
            throw new \InvalidArgumentException('Accepte d’abord une invitation de ce coach.');
        }
    }

    private function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    private function write(callable $fn, string $back, string $success = 'Modification enregistrée.', string $flashType = 'success'): Response
    {
        $db = $this->store->db();
        // Existing global PostgreSQL advisory lock / SQLite BEGIN IMMEDIATE.
        // Check and write are serialized across all coach booking operations.
        $this->store->beginWrite();
        try {
            $fn($db);
            $db->executeStatement('COMMIT');
        } catch (\InvalidArgumentException $e) {
            $db->executeStatement('ROLLBACK');
            $this->addFlash('error', $e->getMessage());
            return $this->redirect($back);
        } catch (\Throwable $e) {
            $db->executeStatement('ROLLBACK');
            throw $e;
        }
        $this->addFlash($flashType, $success);
        return $this->redirect($back);
    }

    #[Route('/coach', name: 'coach_dashboard', methods: ['GET'])]
    public function dashboard(Request $r): Response
    {
        $id = $this->role('coach');
        $db = $this->store->db();
        $week = CoachCalendar::week($r->query->getString('date'));
        $slots = $db->fetchAllAssociative("SELECT s.* FROM coach_slots s WHERE s.coach_id=? AND s.cancelled_at IS NULL AND s.starts_at>=? AND s.starts_at<? ORDER BY s.starts_at", [$id, $week['from'], $week['until']]);
        $participants = $db->fetchAllAssociative("SELECT b.slot_id,b.id booking_id,b.member_id,b.requested_muscles,b.goal,b.sport_level,b.member_notes,u.name member, CASE WHEN EXISTS (SELECT 1 FROM coach_clients c WHERE c.coach_id=s.coach_id AND c.member_id=b.member_id) THEN 1 ELSE 0 END can_plan FROM coach_bookings b JOIN coach_slots s ON s.id=b.slot_id JOIN users u ON u.id=b.member_id WHERE s.coach_id=? AND s.cancelled_at IS NULL AND s.starts_at>=? AND s.starts_at<? AND b.status='confirmed' ORDER BY u.name", [$id, $week['from'], $week['until']]);
        $bySlot = [];
        foreach ($participants as $person) {
            $bySlot[$person['slot_id']][] = $this->preferenceView($person);
        }
        foreach ($slots as &$slot) {
            $slot = $this->groupView($slot);
            $slot['participants'] = $bySlot[$slot['id']] ?? [];
            $slot['booked'] = count($slot['participants']);
        }
        unset($slot);
        $clients = $db->fetchAllAssociative("SELECT u.id,u.name FROM coach_clients c JOIN users u ON u.id=c.member_id WHERE c.coach_id=? AND u.active=1 AND u.role IN ('member','coach') ORDER BY u.name", [$id]);
        return $this->render('coaching/coach.html.twig', $week + $this->preferenceOptions() + ['availabilities' => array_map($this->groupView(...), $this->availabilities($week, $id)), 'slots' => $slots, 'clients' => $clients, 'now' => $this->now(),
            'legacyPermissions' => $db->fetchAllAssociative('SELECT u.id,u.name,c.share_body FROM coach_clients c JOIN users u ON u.id=c.coach_id WHERE c.member_id=? ORDER BY u.name', [$id]),
            'legacyBookings' => $db->fetchAllAssociative("SELECT b.id,s.starts_at,s.ends_at,u.name coach FROM coach_bookings b JOIN coach_slots s ON s.id=b.slot_id JOIN users u ON u.id=s.coach_id WHERE b.member_id=? AND b.status='confirmed' AND s.starts_at>?", [$id, $this->now()]),
            'upcoming' => (int)$db->fetchOne("SELECT COUNT(*) FROM coach_bookings b JOIN coach_slots s ON s.id=b.slot_id WHERE s.coach_id=? AND s.starts_at>? AND s.cancelled_at IS NULL AND b.status='confirmed'", [$id, $this->now()])]);
    }

    private function bookingReturn(Request $request): string
    {
        $week = CoachCalendar::week($request->query->getString('date'));
        return '/coaching?'.http_build_query([
            'date' => $week['start']->format('Y-m-d'),
            'coach' => max(0, $request->query->getInt('coach')),
        ]);
    }

    private function personalBookings(array $week, int $member): array
    {
        if (!$member) {
            return [];
        }

        return $this->store->db()->fetchAllAssociative(
            "SELECT s.starts_at, s.ends_at
             FROM coach_bookings b
             JOIN coach_slots s ON s.id = b.slot_id
             WHERE b.member_id = ? AND b.status = 'confirmed'
               AND s.cancelled_at IS NULL AND s.starts_at < ? AND s.ends_at > ?",
            [$member, $week['until'], $week['from']],
        );
    }

    private function availabilities(array $week, int $coach = 0, int $member = 0): array
    {
        $db = $this->store->db();
        $sql = "SELECT a.*,u.name coach FROM coach_availabilities a JOIN users u ON u.id=a.coach_id AND u.active=1 AND u.role='coach' WHERE a.cancelled_at IS NULL AND a.starts_at>=? AND a.starts_at<?";
        $params = [$week['from'], $week['until']];
        if ($coach) {
            $sql .= ' AND a.coach_id=?';
            $params[] = $coach;
        }
        if ($member) {
            $sql .= ' AND EXISTS (SELECT 1 FROM coach_clients c WHERE c.coach_id=a.coach_id AND c.member_id=?)';
            $params[] = $member;
        }
        $rows = $db->fetchAllAssociative($sql.' ORDER BY a.starts_at', $params);
        $busySql = "SELECT s.coach_id,s.starts_at,s.ends_at FROM coach_slots s WHERE s.cancelled_at IS NULL AND s.starts_at<? AND s.ends_at>? AND (s.availability_id IS NULL OR EXISTS (SELECT 1 FROM coach_bookings b WHERE b.slot_id=s.id AND b.status='confirmed'))";
        $busyParams = [$week['until'], $week['from']];
        if ($coach) {
            $busySql .= ' AND s.coach_id=?';
            $busyParams[] = $coach;
        }
        $byCoach = [];
        foreach ($db->fetchAllAssociative($busySql, $busyParams) as $busy) $byCoach[$busy['coach_id']][] = $busy;
        $personal = $this->personalBookings($week, $member);
        foreach ($rows as &$a) {
            $a['allowed'] = array_map('intval', explode(',', $a['durations']));
            $a['options'] = CoachCalendar::choices($a['starts_at'], $a['ends_at'], $a['allowed'], array_merge($byCoach[$a['coach_id']] ?? [], $personal), time());
        }
        unset($a);
        return $rows;
    }

    #[Route('/coach/disponibilite/{id}/supprimer', methods:['POST'], requirements:['id' => '\d+'])]
    public function removeAvailability(int $id): Response
    {
        $coach = $this->role('coach');
        return $this->write(function(Connection $db) use ($id, $coach) {
            if (!$db->fetchOne('SELECT 1 FROM coach_availabilities WHERE id=? AND coach_id=? AND cancelled_at IS NULL AND ends_at>?', [$id, $coach, $this->now()])) throw new \InvalidArgumentException('Disponibilité introuvable.');
            if ($db->fetchOne("SELECT 1 FROM coach_slots s JOIN coach_bookings b ON b.slot_id=s.id WHERE s.availability_id=? AND s.ends_at>? AND b.status='confirmed'", [$id, $this->now()])) throw new \InvalidArgumentException('Annule d’abord les réservations à venir.');
            $db->update('coach_availabilities', ['cancelled_at' => $this->now()], ['id' => $id, 'coach_id' => $coach]);
        }, '/coach');
    }

    #[Route('/coaching/disponibilite/{id}/reserver', methods:['POST'], requirements:['id' => '\d+'])]
    public function bookAvailability(int $id, Request $r): Response
    {
        $member = $this->role('member');
        return $this->write(function(Connection $db) use ($id, $r, $member) {
            if (!$r->request->getBoolean('consent')) throw new \InvalidArgumentException('Ton accord au suivi est nécessaire.');
            $a = $db->fetchAssociative("SELECT a.* FROM coach_availabilities a JOIN users u ON u.id=a.coach_id AND u.active=1 AND u.role='coach' WHERE a.id=? AND a.cancelled_at IS NULL", [$id]);
            $parts = explode('|', $r->request->getString('choice'));
            $duration = (int)($parts[1] ?? 0);
            if (!$a || count($parts) !== 2 || !in_array($duration, array_map('intval', explode(',', $a['durations'])), true)) throw new \InvalidArgumentException('Durée ou disponibilité invalide.');
            $this->requireCoachClient($db, (int) $a['coach_id'], $member);
            $start = CoachCalendar::utc($parts[0]);
            $end = gmdate('Y-m-d H:i:s', strtotime($start.' UTC')+$duration*60);
            $type = $r->request->getString('type');
            $capacity = $type === 'individual' && $a['individual']?1:($type === 'group'?(int)$a['group_capacity']:0);
            if (!$capacity || $start <= $this->now() || $start < $a['starts_at'] || $end > $a['ends_at'] || (strtotime($start.' UTC')-strtotime($a['starts_at'].' UTC'))%900 !== 0) throw new \InvalidArgumentException('Horaire ou type non autorisé.');
            if ($db->fetchOne("SELECT 1 FROM coach_slots s WHERE s.coach_id=? AND s.cancelled_at IS NULL AND s.starts_at<? AND s.ends_at>? AND (s.availability_id IS NULL OR EXISTS (SELECT 1 FROM coach_bookings b WHERE b.slot_id=s.id AND b.status='confirmed'))", [$a['coach_id'], $end, $start])) throw new \InvalidArgumentException('Cet horaire vient d’être réservé. Actualise le calendrier.');
            if ($db->fetchOne("SELECT 1 FROM coach_bookings b JOIN coach_slots s ON s.id=b.slot_id WHERE b.member_id=? AND b.status='confirmed' AND s.cancelled_at IS NULL AND s.starts_at<? AND s.ends_at>?", [$member, $end, $start])) throw new \InvalidArgumentException('Tu as déjà une séance sur cet horaire.');
            $sid = $this->store->insertAndGetId('coach_slots', ['availability_id' => $id, 'coach_id' => $a['coach_id'], 'starts_at' => $start, 'ends_at' => $end, 'capacity' => $capacity, 'title' => $a['title'], 'description' => $a['description'], 'location' => $a['location'], 'group_muscles' => $type === 'group' ? $a['group_muscles'] : '[]']);
            $db->insert('coach_bookings', ['slot_id' => $sid, 'member_id' => $member, 'status' => 'confirmed', 'created_at' => $this->now()]);
        }, $this->bookingReturn($r).'#mes-reservations', 'Ta réservation est confirmée. Choisis maintenant les muscles et l’objectif dans Mes réservations.', 'booking-success');
    }

    #[Route('/coach/creneau', methods: ['POST'])]
    public function slot(Request $r): Response
    {
        $id = $this->role('coach');
        return $this->write(function (Connection $db) use ($r, $id) {
            $this->role('coach');
            $start = CoachCalendar::utc($r->request->getString('start'));
            $end = CoachCalendar::utc($r->request->getString('end'));
            $durations = array_values(array_intersect([30, 60, 90, 120, 150, 180], array_map('intval', $r->request->all('durations'))));
            $individual = $r->request->getBoolean('individual')?1:0;
            $group = $r->request->getBoolean('group')?$r->request->getInt('capacity'):0;
            $location = trim($r->request->getString('location'));
            if ($start <= $this->now() || $end <= $start || substr($r->request->getString('start'), 0, 10) !== substr($r->request->getString('end'), 0, 10) || !$durations || (!$individual && !$group) || ($r->request->getBoolean('group') && ($group < 2 || $group > 100)) || $location === '' || mb_strlen($location) > 250) throw new \InvalidArgumentException('Vérifie les horaires, la salle, les durées et les types de coaching.');
            if ($db->fetchOne('SELECT 1 FROM coach_availabilities WHERE coach_id=? AND cancelled_at IS NULL AND starts_at<? AND ends_at>?', [$id, $end, $start]) || $db->fetchOne('SELECT 1 FROM coach_slots WHERE coach_id=? AND cancelled_at IS NULL AND starts_at<? AND ends_at>?', [$id, $end, $start])) throw new \InvalidArgumentException('Cette présence chevauche une disponibilité ou séance existante.');
            if ($db->fetchOne("SELECT 1 FROM coach_bookings b JOIN coach_slots s ON s.id=b.slot_id WHERE b.member_id=? AND b.status='confirmed' AND s.cancelled_at IS NULL AND s.starts_at<? AND s.ends_at>?", [$id, $end, $start])) throw new \InvalidArgumentException('Tu as déjà un coaching sur cette plage.');
            $db->insert('coach_availabilities', ['coach_id' => $id, 'starts_at' => $start, 'ends_at' => $end, 'location' => $location, 'title' => mb_substr(trim($r->request->getString('title', 'Coaching')), 0, 150) ?: 'Coaching', 'description' => mb_substr($r->request->getString('description'), 0, 2000), 'durations' => implode(',', $durations), 'individual' => $individual, 'group_capacity' => $group, 'group_muscles' => json_encode($group ? $this->muscleSelection($r, 'group_muscles') : [], JSON_THROW_ON_ERROR)]);
        }, '/coach?date='.rawurlencode(substr($r->request->getString('start'), 0, 10)), 'Créneau publié.');
    }

    #[Route('/coach/creneau/{id}/supprimer', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function removeSlot(int $id): Response
    {
        $coach = $this->role('coach');
        return $this->write(function (Connection $db) use ($id, $coach) {
            if (!$db->fetchOne('SELECT 1 FROM coach_slots WHERE id=? AND coach_id=? AND cancelled_at IS NULL AND starts_at>?', [$id, $coach, $this->now()])) throw new \InvalidArgumentException('Créneau indisponible.');
            if ($db->fetchOne("SELECT 1 FROM coach_bookings WHERE slot_id=? AND status='confirmed'", [$id])) throw new \InvalidArgumentException('Annule d’abord la réservation.');
            $db->update('coach_slots', ['cancelled_at' => $this->now()], ['id' => $id, 'coach_id' => $coach]);
        }, '/coach', 'Créneau retiré.');
    }

    #[Route('/coaching', methods: ['GET'])]
    public function browse(Request $r): Response
    {
        $id = $this->role('member');
        $db = $this->store->db();
        $week = CoachCalendar::week($r->query->getString('date'));
        $filter = max(0, $r->query->getInt('coach'));
        $sql = "SELECT s.*,u.id coach_id,u.name coach,(SELECT COUNT(*) FROM coach_bookings b WHERE b.slot_id=s.id AND b.status='confirmed') booked,(SELECT b.id FROM coach_bookings b WHERE b.slot_id=s.id AND b.member_id=? AND b.status='confirmed') my_booking FROM coach_slots s JOIN users u ON u.id=s.coach_id AND u.active=1 AND u.role='coach' WHERE s.cancelled_at IS NULL AND s.starts_at>=? AND s.starts_at<? AND s.coach_id<>?";
        if (!$this->store->hasCoaching()) {
            throw $this->createAccessDeniedException('Une invitation de ton coach est nécessaire.');
        }
        $sql .= ' AND EXISTS (SELECT 1 FROM coach_clients c WHERE c.coach_id=s.coach_id AND c.member_id=?)';
        $params = [$id, $week['from'], $week['until'], $id, $id];
        if ($filter) {
            $sql .= ' AND s.coach_id=?';
            $params[] = $filter;
        }
        $slots = $db->fetchAllAssociative($sql.' ORDER BY s.starts_at', $params);
        $personal = $this->personalBookings($week, $id);
        foreach ($slots as &$slot) {
            $slot = $this->groupView($slot);
            $slot['personal_overlap'] = false;
            foreach ($personal as $booking) {
                if (CoachCalendar::overlaps(
                    $slot['starts_at'],
                    $slot['ends_at'],
                    $booking['starts_at'],
                    $booking['ends_at'],
                )) {
                    $slot['personal_overlap'] = true;
                    break;
                }
            }
        }
        unset($slot);

        return $this->render('coaching/member.html.twig', $week + $this->preferenceOptions() + [
            'availabilities' => array_map($this->groupView(...), $this->availabilities($week, $filter, $id)), 'slots' => $slots, 'now' => $this->now(), 'filter' => $filter,
            'coaches' => $db->fetchAllAssociative("SELECT u.id,u.name FROM users u JOIN coach_clients c ON c.coach_id=u.id WHERE u.active=1 AND u.role='coach' AND c.member_id=? ORDER BY u.name", [$id]),
            'clients' => $db->fetchAllAssociative('SELECT u.id,u.name,c.share_body FROM coach_clients c JOIN users u ON u.id=c.coach_id WHERE c.member_id=? ORDER BY u.name', [$id]),
            'reservations' => array_map($this->preferenceView(...), $db->fetchAllAssociative("SELECT b.id,b.requested_muscles,b.goal,b.sport_level,b.member_notes,s.starts_at,s.ends_at,u.name coach,b.status FROM coach_bookings b JOIN coach_slots s ON s.id=b.slot_id JOIN users u ON u.id=s.coach_id WHERE b.member_id=? ORDER BY s.starts_at DESC LIMIT 100", [$id]))]);
    }

    #[Route('/coaching/reserver/{id}', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function book(int $id, Request $r): Response
    {
        $member = $this->role('member');
        return $this->write(function (Connection $db) use ($id, $member, $r) {
            $this->role('member');
            if (!$r->request->getBoolean('consent')) throw new \InvalidArgumentException('Ton accord au suivi est nécessaire.');
            $slot = $db->fetchAssociative("SELECT s.* FROM coach_slots s JOIN users u ON u.id=s.coach_id AND u.active=1 AND u.role='coach' WHERE s.id=? AND s.cancelled_at IS NULL AND s.starts_at>?", [$id, $this->now()]);
            if (!$slot || (int)$slot['coach_id'] === $member || (int)$db->fetchOne("SELECT COUNT(*) FROM coach_bookings WHERE slot_id=? AND status='confirmed'", [$id]) >= (int)$slot['capacity']) throw new \InvalidArgumentException('Ce créneau est complet ou indisponible.');
            $this->requireCoachClient($db, (int) $slot['coach_id'], $member);
            if ($db->fetchOne("SELECT 1 FROM coach_bookings b JOIN coach_slots s ON s.id=b.slot_id WHERE b.member_id=? AND b.status='confirmed' AND s.cancelled_at IS NULL AND s.starts_at<? AND s.ends_at>?", [$member, $slot['ends_at'], $slot['starts_at']])) throw new \InvalidArgumentException('Tu as déjà un coaching sur cette plage horaire.');
            if ($db->fetchOne('SELECT 1 FROM coach_slots WHERE coach_id=? AND cancelled_at IS NULL AND starts_at<? AND ends_at>?', [$member, $slot['ends_at'], $slot['starts_at']])) throw new \InvalidArgumentException('Tu as déjà publié un créneau sur cette plage horaire.');
            $db->insert('coach_bookings', ['slot_id' => $id, 'member_id' => $member, 'status' => 'confirmed', 'created_at' => $this->now()]);
        }, $this->bookingReturn($r).'#mes-reservations', 'Ta réservation est confirmée. Choisis maintenant les muscles et l’objectif dans Mes réservations.', 'booking-success');
    }

    #[Route('/coaching/reservation/{id}/preferences', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function updateBookingPreferences(int $id, Request $r): Response
    {
        $member = $this->role('member');
        if (!$this->isCsrfTokenValid('gym', $r->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        return $this->write(function (Connection $db) use ($id, $member, $r) {
            $booking = $db->fetchAssociative(
                "SELECT b.id FROM coach_bookings b JOIN coach_slots s ON s.id=b.slot_id WHERE b.id=? AND b.member_id=? AND b.status='confirmed' AND s.cancelled_at IS NULL AND s.starts_at>?",
                [$id, $member, $this->now()],
            );
            if (!$booking) {
                throw new \InvalidArgumentException('Cette réservation ne peut plus être modifiée.');
            }
            $db->update('coach_bookings', $this->preferences($r), ['id' => $id, 'member_id' => $member]);
        }, $this->bookingReturn($r).'#reservation-'.$id, 'Tes préférences de séance ont été enregistrées.');
    }

    #[Route('/coaching/annuler/{id}', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function cancel(int $id, Request $r): Response
    {
        $u = $this->store->user();
        $coach = $r->query->getString('mode') === 'coach';
        if ($coach) $this->role('coach');
        elseif (!$u || !in_array($u['role'], ['member', 'coach'], true)) throw $this->createAccessDeniedException();
        return $this->write(function (Connection $db) use ($id, $u, $coach) {
            $where = $coach ? 's.coach_id' : 'b.member_id';
            $row = $db->fetchAssociative("SELECT b.id,b.slot_id,s.availability_id FROM coach_bookings b JOIN coach_slots s ON s.id=b.slot_id WHERE b.id=? AND $where=? AND s.starts_at>? AND b.status='confirmed'", [$id, $u['id'], $this->now()]);
            if (!$row) throw new \InvalidArgumentException('Réservation indisponible.');
            $db->update('coach_bookings', ['status' => 'cancelled'], ['id' => $id]);
            if ($row['availability_id'] !== null && !$db->fetchOne("SELECT 1 FROM coach_bookings WHERE slot_id=? AND status='confirmed'", [$row['slot_id']])) $db->update('coach_slots', ['cancelled_at' => $this->now()], ['id' => $row['slot_id']]);
        }, $coach || $u['role'] === 'coach' ? '/coach' : $this->bookingReturn($r), 'Réservation annulée. Une place a été libérée.');
    }

    #[Route('/coaching/retirer/{id}', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function revoke(int $id): Response
    {
        $u = $this->store->user();
        if (!$u || !in_array($u['role'], ['member', 'coach'], true)) throw $this->createAccessDeniedException();
        $member = (int)$u['id'];
        return $this->write(function (Connection $db) use ($id, $member) {
            $db->delete('coach_clients', ['coach_id' => $id, 'member_id' => $member]);
        }, $u['role'] === 'coach'?'/coach':'/coaching', 'Autorisation retirée. Tes réservations ne sont pas annulées.');
    }

    #[Route('/coaching/mesures/{id}', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function shareBody(int $id, Request $r): Response
    {
        $u = $this->store->user();
        if (!$u || !in_array($u['role'], ['member', 'coach'], true)) throw $this->createAccessDeniedException();
        $member = (int)$u['id'];
        return $this->write(function (Connection $db) use ($id, $member, $r) {
            $db->update('coach_clients', ['share_body' => $r->request->getBoolean('share_body')?1:0], ['coach_id' => $id, 'member_id' => $member]);
        }, $u['role'] === 'coach'?'/coach':'/coaching', 'Préférence de confidentialité enregistrée.');
    }

    private function client(int $id): array
    {
        $coach = $this->role('coach');
        $u = $this->store->db()->fetchAssociative("SELECT u.id,u.name,c.share_body FROM coach_clients c JOIN users u ON u.id=c.member_id AND u.active=1 AND u.role IN ('member','coach') WHERE c.coach_id=? AND c.member_id=?", [$coach, $id]);
        if (!$u) throw $this->createNotFoundException();
        return $u;
    }

    private function editable(int $id, int $sid): array
    {
        $row = $this->store->db()->fetchAssociative("SELECT s.* FROM training_sessions s JOIN coach_training_assignments a ON a.session_id=s.id WHERE s.id=? AND s.user_id=? AND a.coach_id=? AND s.status='planned' AND NOT EXISTS (SELECT 1 FROM workouts w WHERE w.session_id=s.id)", [$sid, $id, $this->role('coach')]);
        if (!$row) throw new \InvalidArgumentException('Cette séance ne peut plus être modifiée par le coach.');
        return $row;
    }

    #[Route('/coach/client/{id}', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function progress(int $id, Request $r, PerformanceStats $stats, Nutrition $nutrition): Response
    {
        $client = $this->client($id);
        $db = $this->store->db();
        $period = $r->query->getString('period', 'all');
        if (!in_array($period, ['30', '90', '365', 'all'], true)) $period = 'all';
        $where = 'user_id=?';
        $params = [$id];
        if ($period !== 'all') {
            $where .= ' AND date>=?';
            $params[] = (new \DateTimeImmutable('today'))->modify('-'.((int)$period-1).' days')->format('Y-m-d');
        }
        $metrics = $stats->build($db->iterateAssociative('SELECT date,exercise,sets,reps,weight FROM workouts WHERE '.$where.' ORDER BY date,id', $params), [], $r->query->getString('exercise'));
        $metric = $r->query->getString('metric', 'weight');
        if (!isset(PerformanceStats::METRICS[$metric])) $metric = 'weight';
        $body = [];
        if ((int)$client['share_body'] === 1) {
            $measurements = $db->fetchAllAssociative('SELECT date,weight,muscle_mass,body_fat,waist FROM measurements WHERE '.$where.' ORDER BY date,id', $params);
            $body = BodyCompositionController::charts($measurements);
        }
        $edit = null;
        $items = [];
        if ($sid = $r->query->getInt('edit')) {
            try {
                $edit = $this->editable($id, $sid);
            } catch (\InvalidArgumentException) {
                throw $this->createNotFoundException();
            }
            $items = $db->fetchAllAssociative('SELECT * FROM training_items WHERE session_id=? ORDER BY id', [$sid]);
            $edit['muscle_ids'] = json_decode($edit['muscles'], true)?:[];
        }
        $prefill = [];
        if (!$edit && ($bookingId = $r->query->getInt('booking'))) {
            $booking = $db->fetchAssociative(
                "SELECT b.*,s.title,s.starts_at,s.ends_at FROM coach_bookings b JOIN coach_slots s ON s.id=b.slot_id WHERE b.id=? AND b.member_id=? AND s.coach_id=? AND b.status='confirmed' AND s.cancelled_at IS NULL",
                [$bookingId, $id, $this->role('coach')],
            );
            if (!$booking) {
                throw $this->createNotFoundException();
            }
            $view = $this->preferenceView($booking);
            $start = new \DateTimeImmutable($booking['starts_at'], new \DateTimeZone('UTC'));
            $end = new \DateTimeImmutable($booking['ends_at'], new \DateTimeZone('UTC'));
            $prefill = [
                'title' => $booking['title'],
                'start' => $start->setTimezone(new \DateTimeZone('Europe/Paris'))->format('Y-m-d\TH:i'),
                'duration' => min(300, (int) (($end->getTimestamp() - $start->getTimestamp()) / 60)),
                'muscles' => $view['requested_ids'],
                'notes' => trim(implode("\n", array_filter([$view['goal_label'], $view['level_label'], $booking['member_notes']]))),
            ];
        }
        return $this->render('coaching/client.html.twig', $metrics + ['prefill' => $prefill, 'client' => $client, 'period' => $period, 'metric' => $metric, 'metrics' => PerformanceStats::METRICS, 'line' => $stats->line($metrics['history'], $metric, PerformanceStats::METRICS[$metric][1]), 'body' => $body, 'edit' => $edit, 'items' => $items, 'muscles' => $nutrition->catalog('MUSCLE_LABELS'),
            'sessions' => $db->fetchAllAssociative("SELECT s.*,CASE WHEN a.coach_id=? AND s.status='planned' AND NOT EXISTS (SELECT 1 FROM workouts w WHERE w.session_id=s.id) THEN 1 ELSE 0 END editable, (SELECT COUNT(*) FROM training_items t WHERE t.session_id=s.id) exercise_count FROM training_sessions s LEFT JOIN coach_training_assignments a ON a.session_id=s.id WHERE s.user_id=? ORDER BY s.starts_at DESC LIMIT 200", [$this->role('coach'), $id])]);
    }

    private function number(mixed $value, float $min, float $max, bool $integer = false): float|int
    {
        if (!is_numeric($value) || !is_finite((float)$value) || (float)$value < $min || (float)$value > $max || ($integer && floor((float)$value) != (float)$value)) throw new \InvalidArgumentException('Valeur d’exercice invalide.');
        return $integer?(int)$value:(float)$value;
    }

    #[Route('/coach/client/{id}/seance', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function assign(int $id, Request $r, Nutrition $nutrition): Response
    {
        $this->client($id);
        return $this->write(function (Connection $db) use ($id, $r, $nutrition) {
            $this->client($id);
            $coach = $this->role('coach');
            $title = trim($r->request->getString('title'));
            $date = $r->request->getString('start');
            CoachCalendar::utc($date);
            if ($title === '' || mb_strlen($title) > 150) throw new \InvalidArgumentException('Renseigne le titre de la séance.');
            $duration = $this->number($r->request->get('duration'), 10, 300, true);
            $groups = $r->request->all('muscles');
            $catalog = $nutrition->catalog('MUSCLE_LABELS');
            if (!$groups || array_filter($groups, fn($g) => !is_string($g) || !isset($catalog[$g]))) throw new \InvalidArgumentException('Choisis les muscles travaillés.');
            $items = $r->request->all('items');
            if (!$items || count($items) > 20) throw new \InvalidArgumentException('Ajoute entre 1 et 20 exercices.');
            $exercises = [];
            foreach ($items as $item) {
                if (!is_array($item) || !is_string($item['name'] ?? null)) throw new \InvalidArgumentException('Exercice invalide.');
                $name = trim($item['name']);
                if ($name === '') continue;
                if (mb_strlen($name) > 250) throw new \InvalidArgumentException('Nom d’exercice trop long.');
                $exercises[] = ['exercise' => $name, 'sets' => $this->number($item['sets'] ?? null, 1, 50, true), 'reps' => $this->number($item['reps'] ?? null, 1, 200, true), 'weight' => $this->number($item['weight'] ?? null, 0, 1000)];
            }
            if (!$exercises) throw new \InvalidArgumentException('Ajoute au moins un exercice.');
            $data = ['user_id' => $id, 'title' => $title, 'starts_at' => str_replace('T', ' ', $date), 'duration_minutes' => $duration, 'preset' => 'custom', 'muscles' => json_encode(array_values(array_unique($groups))), 'notes' => mb_substr($r->request->getString('notes'), 0, 5000)];
            $sid = $r->request->getInt('session_id');
            if ($sid) {
                $this->editable($id, $sid);
                $db->update('training_sessions', $data, ['id' => $sid, 'user_id' => $id]);
                $db->delete('training_items', ['session_id' => $sid]);
            } else {
                $sid = $this->store->insertAndGetId('training_sessions', $data);
                $db->insert('coach_training_assignments', ['session_id' => $sid, 'coach_id' => $coach]);
            }
            foreach ($exercises as $exercise) $db->insert('training_items', ['session_id' => $sid]+$exercise);
        }, '/coach/client/'.$id, 'Séance ajoutée ou actualisée dans le planning du sportif.');
    }

    #[Route('/coach/client/{id}/seance/{sid}/supprimer', methods: ['POST'], requirements: ['id' => '\d+', 'sid' => '\d+'])]
    public function deleteSession(int $id, int $sid): Response
    {
        $this->client($id);
        return $this->write(function (Connection $db) use ($id, $sid) {
            $this->client($id);
            $this->editable($id, $sid);
            $db->delete('training_sessions', ['id' => $sid, 'user_id' => $id]);
        }, '/coach/client/'.$id, 'Séance retirée du planning.');
    }
}
