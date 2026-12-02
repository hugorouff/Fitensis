<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\CoachInvitation;
use App\Service\GymStore;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class CoachInvitationController extends AbstractController
{
    public function __construct(
        private readonly GymStore $store,
        private readonly CoachInvitation $invitations,
        private readonly HttpClientInterface $http,
    ) {
    }

    private function coach(): array
    {
        $user = $this->store->user();
        if (!$user || $user['role'] !== 'coach') {
            throw $this->createAccessDeniedException();
        }
        return $user;
    }

    #[Route('/coach/invitations', name: 'coach_invitations', methods: ['GET'])]
    public function index(): Response
    {
        $coach = $this->coach();
        return $this->render('coaching/invitations.html.twig', [
            'invitations' => $this->store->db()->fetchAllAssociative(
                'SELECT id,email,created_at,expires_at,sent_at,accepted_at,revoked_at,declined_at FROM coach_invitations WHERE coach_id=? ORDER BY created_at DESC LIMIT 100',
                [$coach['id']],
            ),
            'now' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    #[Route('/coach/invitations', name: 'coach_invite_send', methods: ['POST'])]
    public function send(Request $request): Response
    {
        $coach = $this->coach();
        $email = strtolower(trim($request->request->getString('email')));
        $message = trim($request->request->getString('message'));
        $key = $_SERVER['FITENSIS_BREVO_API_KEY'] ?? getenv('FITENSIS_BREVO_API_KEY') ?: '';
        $from = $_SERVER['FITENSIS_MAIL_FROM'] ?? getenv('FITENSIS_MAIL_FROM') ?: 'noreply@datensis.com';
        if ($email === '') {
            $this->addFlash('error', 'Renseigne l’adresse mail du sportif.');
            return $this->redirectToRoute('coach_invitations');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            $this->addFlash('error', 'L’adresse mail du sportif est invalide.');
            return $this->redirectToRoute('coach_invitations');
        }
        if (strcasecmp($email, $coach['email']) === 0) {
            $this->addFlash('error', 'Tu ne peux pas inviter ton propre compte coach.');
            return $this->redirectToRoute('coach_invitations');
        }
        if (mb_strlen($message, 'UTF-8') > 1500) {
            $this->addFlash('error', 'Le message ne doit pas dépasser 1 500 caractères.');
            return $this->redirectToRoute('coach_invitations');
        }
        if (!$key || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $this->addFlash('error', 'L’envoi de mails Fitensis n’est pas encore configuré.');
            return $this->redirectToRoute('coach_invitations');
        }
        $token = bin2hex(random_bytes(32));
        $id = bin2hex(random_bytes(16));
        $now = gmdate('Y-m-d H:i:s');
        $expiry = gmdate('Y-m-d H:i:s', time() + 7 * 86400);
        try {
            $this->invitations->atomic(function (Connection $db) use ($coach, $email, $token, $id, $now, $expiry): void {
                if ((int) $db->fetchOne('SELECT COUNT(*) FROM coach_invitations WHERE coach_id=? AND created_at>=?', [$coach['id'], gmdate('Y-m-d H:i:s', time() - 3600)]) >= 10) {
                    throw new \InvalidArgumentException('Limite d’invitations atteinte. Réessaie plus tard.');
                }
                if ($db->fetchOne('SELECT 1 FROM coach_clients c JOIN users u ON u.id=c.member_id WHERE c.coach_id=? AND LOWER(u.email)=?', [$coach['id'], $email])) {
                    throw new \InvalidArgumentException('Ce sportif est déjà dans tes clients.');
                }
                $db->executeStatement('UPDATE coach_invitations SET revoked_at=? WHERE coach_id=? AND email=? AND accepted_at IS NULL AND revoked_at IS NULL AND declined_at IS NULL', [$now, $coach['id'], $email]);
                $db->insert('coach_invitations', ['id' => $id, 'coach_id' => $coach['id'], 'email' => $email, 'token_hash' => hash('sha256', $token), 'created_at' => $now, 'expires_at' => $expiry]);
            });
        } catch (\InvalidArgumentException $error) {
            $this->addFlash('error', $error->getMessage());
            return $this->redirectToRoute('coach_invitations');
        }
        $url = 'https://fitensis.datensis.io/invitation-coaching/'.$token;
        $message = $message ?: 'Je t’invite à rejoindre mon accompagnement sportif sur Fitensis afin de préparer tes séances et suivre ta progression.';
        $accepted = false;
        try {
            $response = $this->http->request('POST', 'https://api.brevo.com/v3/smtp/email', [
                'headers' => ['api-key' => $key, 'accept' => 'application/json'],
                'max_redirects' => 0,
                'timeout' => 10,
                'json' => [
                    'sender' => ['name' => 'Fitensis', 'email' => $from],
                    'to' => [['email' => $email]],
                    'subject' => 'Fitensis — Ton invitation au coaching',
                    'htmlContent' => $this->renderView('coaching/invitation_email.html.twig', ['coach' => $coach['name'], 'message' => $message, 'url' => $url, 'expiry' => $expiry]),
                    'textContent' => $coach['name']." t’invite sur Fitensis.\n\n".$message."\n\nOuvre ce lien, connecte-toi ou crée un compte Sportif avec l’adresse invitée, puis accepte l’accompagnement.\n".$url."\nInvitation valable 7 jours.",
                ],
            ]);
            $accepted = $response->getStatusCode() === 201;
        } catch (\Throwable) {
            // Ne jamais enregistrer le secret Brevo ou le lien dans les logs.
        }
        if ($accepted) {
            $this->store->db()->update('coach_invitations', ['sent_at' => gmdate('Y-m-d H:i:s')], ['id' => $id]);
            $this->addFlash('success', 'Invitation transmise au service de messagerie.');
        } else {
            $this->addFlash('error', 'Envoi non confirmé par Brevo. Vérifie la configuration, puis renvoie une invitation.');
        }
        return $this->redirectToRoute('coach_invitations');
    }

    #[Route('/coach/invitations/{id}/revoquer', name: 'coach_invite_revoke', methods: ['POST'], requirements: ['id' => '[a-f0-9]{32}'])]
    public function revoke(string $id): Response
    {
        $coach = $this->coach();
        $this->invitations->atomic(fn (Connection $db) => $db->executeStatement(
            'UPDATE coach_invitations SET revoked_at=? WHERE id=? AND coach_id=? AND accepted_at IS NULL AND revoked_at IS NULL AND declined_at IS NULL',
            [gmdate('Y-m-d H:i:s'), $id, $coach['id']],
        ));
        return $this->redirectToRoute('coach_invitations');
    }

    #[Route('/coach/sportifs/{id}/retirer', name: 'coach_remove_member', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function removeMember(int $id): Response
    {
        $coach = $this->coach();
        $this->invitations->atomic(function (Connection $db) use ($coach, $id): void {
            $member = $db->fetchAssociative('SELECT u.email FROM users u JOIN coach_clients c ON c.member_id=u.id WHERE c.coach_id=? AND c.member_id=?', [$coach['id'], $id]);
            if (!$member) {
                return;
            }
            $db->delete('coach_clients', ['coach_id' => $coach['id'], 'member_id' => $id]);
            $db->executeStatement('UPDATE coach_invitations SET revoked_at=? WHERE coach_id=? AND LOWER(email)=LOWER(?) AND accepted_at IS NULL AND revoked_at IS NULL AND declined_at IS NULL', [gmdate('Y-m-d H:i:s'), $coach['id'], $member['email']]);
        });
        $this->addFlash('success', 'Accompagnement terminé. Les réservations existantes sont conservées.');
        return $this->redirect('/coach#sportifs');
    }

    #[Route('/invitation-coaching/{token}', name: 'coach_invite_open', methods: ['GET'], requirements: ['token' => '[a-f0-9]{64}'])]
    public function open(string $token, Request $request): Response
    {
        $hash = hash('sha256', $token);
        $request->getSession()->remove('coach_invitation');
        if ($this->invitations->current($hash)) {
            $request->getSession()->set('coach_invitation', $hash);
        }
        return $this->redirectToRoute('coach_invite_landing');
    }

    #[Route('/invitation-coaching', name: 'coach_invite_landing', methods: ['GET'])]
    public function landing(Request $request): Response
    {
        $invite = $this->invitations->current((string) $request->getSession()->get('coach_invitation', ''));
        $user = $this->store->user();
        if (!$invite) {
            $request->getSession()->remove('coach_invitation');
        }
        $correct = $invite && $user && $user['role'] === 'member' && strcasecmp($invite['email'], $user['email']) === 0;
        return $this->render('coaching/invitation.html.twig', ['invite' => $invite ? ['coach_name' => $invite['coach_name'], 'expires_at' => $invite['expires_at']] : null, 'connected' => (bool) $user, 'correct' => $correct], new Response('', $invite ? 200 : 404));
    }

    #[Route('/invitation-coaching/decliner', name: 'coach_invite_decline', methods: ['POST'])]
    public function decline(Request $request): Response
    {
        $user = $this->store->user();
        if (!$this->isCsrfTokenValid('gym', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        if (!$user || !$this->invitations->decline((string) $request->getSession()->get('coach_invitation', ''), (int) $user['id'])) {
            $this->addFlash('error', 'Invitation indisponible ou compte incorrect.');
            return $this->redirectToRoute('coach_invite_landing');
        }
        $request->getSession()->remove('coach_invitation');
        $this->addFlash('success', 'Invitation déclinée. Aucun accès n’a été accordé au coach.');
        return $this->redirectToRoute('home');
    }

    #[Route('/invitation-coaching/accepter', name: 'coach_invite_accept', methods: ['POST'])]
    public function accept(Request $request): Response
    {
        $user = $this->store->user();
        if (!$user || !$request->request->getBoolean('consent') || !$this->invitations->accept((string) $request->getSession()->get('coach_invitation', ''), (int) $user['id'])) {
            $this->addFlash('error', 'Invitation indisponible ou compte incorrect.');
            return $this->redirectToRoute('coach_invite_landing');
        }
        $request->getSession()->remove('coach_invitation');
        $this->addFlash('success', 'Invitation acceptée. Ton espace Coaching est maintenant accessible.');
        return $this->redirect('/coaching');
    }
}
