<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\CoachInitialInterview;
use App\Service\GymStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CoachInitialInterviewController extends AbstractController
{
    public function __construct(private readonly GymStore $store)
    {
    }

    private function coach(): array
    {
        $user = $this->store->user();
        if (!$user || $user['role'] !== 'coach') {
            throw $this->createAccessDeniedException();
        }
        return $user;
    }

    private function contact(string $id): array
    {
        $contact = $this->store->db()->fetchAssociative(
            'SELECT * FROM coach_crm_contacts WHERE id = ? AND coach_id = ?',
            [$id, $this->coach()['id']],
        );
        if (!$contact) {
            throw $this->createNotFoundException();
        }
        return $contact;
    }

    #[Route('/coach/crm/contact/{id}/entretiens', name: 'coach_crm_interviews', methods: ['GET'], requirements: ['id' => '[a-f0-9]{32}'])]
    public function index(string $id): Response
    {
        $contact = $this->contact($id);
        $interviews = $this->store->db()->fetchAllAssociative(
            'SELECT id, interview_date, outcome FROM coach_crm_interviews WHERE contact_id = ? ORDER BY interview_date DESC, created_at DESC LIMIT 100',
            [$id],
        );
        return $this->render('coaching/crm_interviews.html.twig', [
            'contact' => $contact,
            'interviews' => $interviews,
            'outcomes' => CoachInitialInterview::OUTCOMES,
            'goals' => CoachInitialInterview::GOALS,
            'muscles' => CoachInitialInterview::MUSCLES,
            'levels' => CoachInitialInterview::LEVELS,
            'durations' => CoachInitialInterview::DURATIONS,
            'today' => (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris')))->format('Y-m-d'),
        ]);
    }

    #[Route('/coach/crm/contact/{id}/entretiens', name: 'coach_crm_interview_create', methods: ['POST'], requirements: ['id' => '[a-f0-9]{32}'])]
    public function create(string $id, Request $request): Response
    {
        $this->contact($id);
        if (!$this->isCsrfTokenValid('gym', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $form = $request->request;
        $data = [];
        $valid = true;
        foreach (['experience', 'short_term', 'medium_term', 'long_term', 'habits', 'constraints', 'observations', 'reasons', 'plan'] as $field) {
            $data[$field] = trim($form->getString($field));
            $valid = $valid && strlen($data[$field]) <= 8000;
        }
        foreach (['goals' => CoachInitialInterview::GOALS, 'muscles' => CoachInitialInterview::MUSCLES] as $field => $allowed) {
            $values = $form->all($field);
            foreach ($values as $value) {
                $valid = $valid && is_string($value) && in_array($value, $allowed, true);
            }
            $data[$field] = array_values(array_intersect($allowed, array_filter($values, 'is_string')));
        }
        foreach (['sessions' => [1, 21], 'motivation' => [1, 10]] as $field => [$min, $max]) {
            $value = $form->getString($field);
            $valid = $valid && ($value === '' || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]) !== false);
            $data[$field] = $value;
        }
        $data['level'] = $form->getString('level');
        $data['duration'] = $form->getString('duration');
        $valid = $valid && in_array($data['level'], CoachInitialInterview::LEVELS, true);
        $valid = $valid && ($data['duration'] === '' || in_array($data['duration'], array_map('strval', CoachInitialInterview::DURATIONS), true));
        // Optional body measurements require the coach to attest explicit consent.
        $data['body_consent'] = $form->getString('body_consent') === '1';
        foreach (['weight' => [20, 500], 'height' => [80, 260]] as $field => [$min, $max]) {
            $value = $data['body_consent'] ? str_replace(',', '.', trim($form->getString($field))) : '';
            $valid = $valid && ($value === '' || (is_numeric($value) && (float) $value >= $min && (float) $value <= $max));
            $data[$field] = $value;
        }
        $date = $form->getString('interview_date');
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $outcome = $form->getString('outcome');
        if (!$valid || !$parsed || $parsed->format('Y-m-d') !== $date || !isset(CoachInitialInterview::OUTCOMES[$outcome])) {
            $this->addFlash('error', 'Vérifie les informations du premier entretien.');
            return $this->redirectToRoute('coach_crm_interviews', ['id' => $id]);
        }
        $interviewId = bin2hex(random_bytes(16));
        $this->store->db()->insert('coach_crm_interviews', [
            'id' => $interviewId,
            'contact_id' => $id,
            'created_at' => gmdate('Y-m-d H:i:s'),
            'interview_date' => $date,
            'outcome' => $outcome,
            'details' => json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
        return $this->redirectToRoute('coach_crm_interview_document', ['id' => $interviewId]);
    }

    #[Route('/coach/crm/entretien/{id}', name: 'coach_crm_interview_document', methods: ['GET'], requirements: ['id' => '[a-f0-9]{32}'])]
    public function document(string $id, Request $request): Response
    {
        $coach = $this->coach();
        $row = $this->store->db()->fetchAssociative(
            'SELECT i.*, c.name AS contact_name, c.email AS contact_email FROM coach_crm_interviews i JOIN coach_crm_contacts c ON c.id = i.contact_id WHERE i.id = ? AND c.coach_id = ?',
            [$id, $coach['id']],
        );
        if (!$row) {
            throw $this->createNotFoundException();
        }
        $data = json_decode($row['details'], true, 512, JSON_THROW_ON_ERROR);
        $response = $this->render('coaching/crm_interview_document.html.twig', [
            'interview' => $row,
            'data' => $data,
            'analysis' => CoachInitialInterview::analyse($data, $row['outcome']),
            'coach' => $coach['name'],
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        if ($request->query->getBoolean('download')) {
            $response->headers->set('Content-Disposition', 'attachment; filename="fitensis-entretien-'.$id.'.html"');
        }
        return $response;
    }

    #[Route('/coach/crm/entretien/{id}/supprimer', name: 'coach_crm_interview_delete', methods: ['POST'], requirements: ['id' => '[a-f0-9]{32}'])]
    public function delete(string $id, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('gym', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $db = $this->store->db();
        $contact = $db->fetchOne('SELECT i.contact_id FROM coach_crm_interviews i JOIN coach_crm_contacts c ON c.id = i.contact_id WHERE i.id = ? AND c.coach_id = ?', [$id, $this->coach()['id']]);
        if (!$contact) {
            throw $this->createNotFoundException();
        }
        $db->delete('coach_crm_interviews', ['id' => $id, 'contact_id' => $contact]);
        return $this->redirectToRoute('coach_crm_interviews', ['id' => $contact]);
    }
}
