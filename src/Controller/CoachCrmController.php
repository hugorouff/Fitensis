<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\GymStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CoachCrmController extends AbstractController
{
    public function __construct(private readonly GymStore $store)
    {
    }

    private function coachId(): int
    {
        $user = $this->store->user();
        if (!$user || $user['role'] !== 'coach') {
            throw $this->createAccessDeniedException();
        }

        return (int) $user['id'];
    }

    #[Route('/coach/crm', name: 'coach_crm', methods: ['GET'])]
    public function index(): Response
    {
        $id = $this->coachId();
        $db = $this->store->db();
        $contacts = [];
        foreach ($db->fetchAllAssociative('SELECT * FROM coach_crm_contacts WHERE coach_id=? ORDER BY name', [$id]) as $row) {
            $contacts[$row['email']] = $row + ['status' => 'Prospect', 'member_id' => null];
        }
        $now = gmdate('Y-m-d H:i:s');
        foreach ($db->fetchAllAssociative('SELECT email, accepted_at, revoked_at, declined_at, expires_at, sent_at FROM coach_invitations WHERE coach_id=? ORDER BY created_at ASC, id ASC', [$id]) as $row) {
            $email = strtolower($row['email']);
            $contacts[$email] ??= ['id' => null, 'email' => $email, 'name' => $email, 'notes' => '', 'follow_up' => null, 'member_id' => null];
            $contacts[$email]['status'] = $row['accepted_at'] ? 'Accompagnement terminé' : ($row['declined_at'] ? 'Invitation déclinée' : ($row['revoked_at'] ? 'Invitation révoquée' : ($row['expires_at'] <= $now ? 'Invitation expirée' : ($row['sent_at'] ? 'Invitation envoyée' : 'Envoi non confirmé'))));
        }
        foreach ($db->fetchAllAssociative('SELECT u.id,u.name,u.email FROM coach_clients c JOIN users u ON u.id=c.member_id WHERE c.coach_id=? AND u.active=1', [$id]) as $row) {
            $email = strtolower($row['email']);
            $contacts[$email] ??= ['id' => null, 'email' => $email, 'notes' => '', 'follow_up' => null];
            $contacts[$email]['name'] = $row['name'];
            $contacts[$email]['member_id'] = $row['id'];
            $contacts[$email]['status'] = 'Accompagnement actif';
        }
        $counts = ['Prospect' => 0, 'Invitation envoyée' => 0, 'Accompagnement actif' => 0];
        foreach ($contacts as $row) {
            if (isset($counts[$row['status']])) {
                ++$counts[$row['status']];
            }
        }
        $upcoming = $db->fetchAllAssociative("SELECT s.id,s.starts_at,s.ends_at,s.title,s.location,COUNT(b.id) booked FROM coach_slots s JOIN coach_bookings b ON b.slot_id=s.id AND b.status='confirmed' WHERE s.coach_id=? AND s.cancelled_at IS NULL AND s.starts_at>? GROUP BY s.id,s.starts_at,s.ends_at,s.title,s.location ORDER BY s.starts_at LIMIT 50", [$id, $now]);
        return $this->render('coaching/crm.html.twig', ['contacts' => array_values($contacts), 'counts' => $counts, 'upcoming' => $upcoming]);
    }

    #[Route('/coach/crm/contact', name: 'coach_crm_save', methods: ['POST'])]
    public function save(Request $request): Response
    {
        $id = $this->coachId();
        if (!$this->isCsrfTokenValid('gym', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $email = strtolower(trim($request->request->getString('email')));
        $name = trim($request->request->getString('name'));
        $notes = trim($request->request->getString('notes'));
        $date = $request->request->getString('follow_up');
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 || $name === '' || mb_strlen($name) > 150 || mb_strlen($notes) > 2000 || ($date !== '' && (!$parsed || $parsed->format('Y-m-d') !== $date))) {
            $this->addFlash('error', 'Vérifie les informations du contact.');
            return $this->redirectToRoute('coach_crm');
        }
        $this->store->db()->executeStatement('INSERT INTO coach_crm_contacts (id,coach_id,email,name,notes,follow_up,created_at) VALUES (?,?,?,?,?,?,?) ON CONFLICT(coach_id,email) DO UPDATE SET name=excluded.name,notes=excluded.notes,follow_up=excluded.follow_up', [bin2hex(random_bytes(16)), $id, $email, $name, $notes, $date ?: null, gmdate('Y-m-d H:i:s')]);
        $this->addFlash('success', 'Fiche CRM enregistrée.');
        return $this->redirectToRoute('coach_crm');
    }

    #[Route('/coach/crm/contact/{id}/supprimer', name: 'coach_crm_delete', methods: ['POST'], requirements: ['id' => '[a-f0-9]{32}'])]
    public function delete(string $id, Request $request): Response
    {
        $coach = $this->coachId();
        if (!$this->isCsrfTokenValid('gym', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $db = $this->store->db();
        if ($db->fetchOne('SELECT 1 FROM coach_crm_interviews i JOIN coach_crm_contacts c ON c.id=i.contact_id WHERE c.id=? AND c.coach_id=? LIMIT 1', [$id, $coach]) || $db->fetchOne('SELECT 1 FROM coach_crm_reports r JOIN coach_crm_contacts c ON c.id=r.contact_id WHERE c.id=? AND c.coach_id=? LIMIT 1', [$id, $coach])) {
            $this->addFlash('error', 'Cette fiche contient des bilans. Elle est conservée pour éviter de supprimer son historique.');
            return $this->redirectToRoute('coach_crm');
        }
        $db->delete('coach_crm_contacts', ['id' => $id, 'coach_id' => $coach]);
        $this->addFlash('success', 'Notes CRM supprimées. Les invitations et accompagnements restent inchangés.');
        return $this->redirectToRoute('coach_crm');
    }
}
