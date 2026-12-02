<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\CoachCrmReport;
use App\Service\GymStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CoachCrmReportController extends AbstractController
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

    private function contact(string $id): array
    {
        $contact = $this->store->db()->fetchAssociative(
            'SELECT * FROM coach_crm_contacts WHERE id = ? AND coach_id = ?',
            [$id, $this->coachId()],
        );
        if (!$contact) {
            throw $this->createNotFoundException();
        }
        return $contact;
    }

    #[Route('/coach/crm/contact/{id}/bilans', name: 'coach_crm_reports', methods: ['GET'], requirements: ['id' => '[a-f0-9]{32}'])]
    public function index(string $id): Response
    {
        $contact = $this->contact($id);
        $reports = $this->store->db()->fetchAllAssociative(
            'SELECT * FROM coach_crm_reports WHERE contact_id = ? ORDER BY created_at DESC, id DESC LIMIT 100',
            [$id],
        );
        return $this->render('coaching/crm_reports.html.twig', ['contact' => $contact, 'reports' => $reports]);
    }

    #[Route('/coach/crm/contact/{id}/bilans', name: 'coach_crm_report_create', methods: ['POST'], requirements: ['id' => '[a-f0-9]{32}'])]
    public function create(string $id, Request $request): Response
    {
        $this->contact($id);
        if (!$this->isCsrfTokenValid('gym', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $data = [];
        foreach (['objective', 'actions', 'feedback', 'factors', 'next_steps'] as $field) {
            $value = trim($request->request->getString($field));
            if (mb_strlen($value) > 4000 || ($field === 'objective' && $value === '')) {
                $this->addFlash('error', 'Renseigne un objectif et limite chaque texte à 4 000 caractères.');
                return $this->redirectToRoute('coach_crm_reports', ['id' => $id]);
            }
            $data[$field] = $value;
        }
        $outcome = $request->request->getString('outcome');
        if (!in_array($outcome, ['positive', 'mixed', 'negative', 'pending'], true) || ($outcome !== 'pending' && $data['feedback'] === '')) {
            $this->addFlash('error', 'Renseigne le retour observé ou sélectionne « Pas de retour ».');
            return $this->redirectToRoute('coach_crm_reports', ['id' => $id]);
        }
        $metricName = trim($request->request->getString('metric_name'));
        $target = str_replace(',', '.', trim($request->request->getString('target_value')));
        $actual = str_replace(',', '.', trim($request->request->getString('actual_value')));
        $direction = $request->request->getString('metric_direction', 'at_least');
        $hasMetric = $metricName !== '' || $target !== '' || $actual !== '';
        if (!in_array($direction, ['at_least', 'at_most'], true) || mb_strlen($metricName) > 120 || ($hasMetric && ($metricName === '' || !preg_match('/^-?[0-9]{1,9}(?:\.[0-9]{1,4})?$/D', $target) || !preg_match('/^-?[0-9]{1,9}(?:\.[0-9]{1,4})?$/D', $actual)))) {
            $this->addFlash('error', 'Renseigne un indicateur, sa cible et son résultat, ou laisse les trois champs vides.');
            return $this->redirectToRoute('coach_crm_reports', ['id' => $id]);
        }
        $data += ['metric_name' => $metricName, 'target_value' => $target, 'actual_value' => $actual, 'metric_direction' => $direction];
        $reportId = bin2hex(random_bytes(16));
        $this->store->db()->insert('coach_crm_reports', $data + [
            'id' => $reportId,
            'contact_id' => $id,
            'created_at' => gmdate('Y-m-d H:i:s'),
            'outcome' => $outcome,
        ]);
        return $this->redirectToRoute('coach_crm_report_document', ['id' => $reportId]);
    }

    #[Route('/coach/crm/bilan/{id}', name: 'coach_crm_report_document', methods: ['GET'], requirements: ['id' => '[a-f0-9]{32}'])]
    public function document(string $id, Request $request): Response
    {
        $coach = $this->coachId();
        $report = $this->store->db()->fetchAssociative(
            'SELECT r.*, c.name AS contact_name, c.email AS contact_email FROM coach_crm_reports r JOIN coach_crm_contacts c ON c.id = r.contact_id WHERE r.id = ? AND c.coach_id = ?',
            [$id, $coach],
        );
        if (!$report) {
            throw $this->createNotFoundException();
        }
        $response = $this->render('coaching/crm_document.html.twig', ['report' => $report, 'analysis' => CoachCrmReport::analyse($report), 'coach' => $this->store->user()['name']]);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        if ($request->query->getBoolean('download')) {
            $response->headers->set('Content-Disposition', 'attachment; filename="fitensis-bilan-'.$id.'.html"');
        }
        return $response;
    }
}
