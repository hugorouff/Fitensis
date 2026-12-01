<?php

namespace App\Controller;

use App\Service\GymStore;
use App\Service\CoachInvitation;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

class AuthController extends AbstractController
{
    #[Route('/connexion', name: 'login', methods: ['GET', 'POST'])]
    public function login(Request $r, GymStore $store): Response
    {
        if ($r->isMethod('GET') && $store->user()) {
            return $this->redirectToRoute($r->getSession()->has('coach_invitation') ? 'coach_invite_landing' : ($store->user()['role'] === 'coach' ? 'coach_dashboard' : 'home'));
        }
        $error = null;
        $email = '';
        if ($r->isMethod('POST')) {
            $email = trim($r->request->getString('email'));
            $db = $store->db();
            $db->executeStatement(
                'CREATE TABLE IF NOT EXISTS login_attempts(key TEXT PRIMARY KEY,failures INTEGER NOT NULL,blocked_until INTEGER NOT NULL)',
            );
            $key = hash('sha256', $r->getClientIp() ?? 'local');
            $attempt = $db->fetchAssociative('SELECT * FROM login_attempts WHERE key=?', [$key]);
            if (
                $attempt &&
                (int) $attempt['failures'] >= 8 &&
                (int) $attempt['blocked_until'] > time()
            ) {
                $error = 'Trop de tentatives. Réessaie dans 15 minutes.';
            } else {
                $u = $db->fetchAssociative('SELECT * FROM users WHERE LOWER(email)=LOWER(?) AND active=1', [
                    $email,
                ]);
                if ($u && password_verify($r->request->get('password', ''), $u['password'])) {
                    $db->delete('login_attempts', ['key' => $key]);
                    $r->getSession()->migrate(true);
                    $r->getSession()->set('user_id', $u['id']);
                    return $this->redirectToRoute($r->getSession()->has('coach_invitation') ? 'coach_invite_landing' : ($u['role'] === 'coach' ? 'coach_dashboard' : 'home'));
                }
                $n =
                    $attempt && $attempt['blocked_until'] > time()
                        ? (int) $attempt['failures'] + 1
                        : 1;
                $db->executeStatement(
                    'INSERT INTO login_attempts(key,failures,blocked_until) VALUES(?,?,?) ON CONFLICT(key) DO UPDATE SET failures=excluded.failures,blocked_until=excluded.blocked_until',
                    [$key, $n, time() + 900],
                );
                $error = 'Adresse mail ou mot de passe incorrect.';
            }
        }
        return $this->render('login.html.twig', compact('error', 'email'));
    }

    #[Route('/inscription', name: 'register', methods: ['GET', 'POST'])]
    public function register(Request $r, GymStore $store, CoachInvitation $invitations): Response
    {
        if ($store->user()) {
            return $this->redirectToRoute($r->getSession()->has('coach_invitation') ? 'coach_invite_landing' : ($store->user()['role'] === 'coach' ? 'coach_dashboard' : 'home'));
        }
        $error = null;
        $name = '';
        $email = '';
        $role = 'member';
        $invite = $invitations->current((string) $r->getSession()->get('coach_invitation', ''));
        if (!$invite) {
            $r->getSession()->remove('coach_invitation');
        } else {
            $email = $invite['email'];
        }
        if ($r->isMethod('POST')) {
            $name = trim($r->request->getString('name'));
            $email = mb_strtolower(trim($r->request->getString('email')));
            $role = $r->request->getString('role', 'member');
            $password = $r->request->getString('password');
            $confirmation = $r->request->getString('confirmation');
            if ($invite && ($role !== 'member' || strcasecmp($email, $invite['email']) !== 0)) {
                $error = 'Crée un compte Sportif avec l’adresse invitée.';
                $role = 'member';
                $email = $invite['email'];
            } elseif (!in_array($role, ['member', 'coach'], true)) {
                $error = 'Choisis un profil Sportif ou Coach.';
                $role = 'member';
            } elseif (mb_strlen($name) < 2 || mb_strlen($name) > 150) {
                $error = 'Renseigne ton nom (2 à 150 caractères).';
            } elseif (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Renseigne une adresse mail valide.';
            } elseif (strlen($password) < 12 || strlen($password) > 72) {
                $error = 'Choisis un mot de passe de 12 à 72 caractères.';
            } elseif ($password !== $confirmation) {
                $error = 'Les deux mots de passe ne correspondent pas.';
            } else {
                try {
                    // Only the two public roles are accepted; admin is never self-assigned.
                    $id = $store->insertAndGetId('users', [
                        'name' => $name,
                        'email' => $email,
                        'password' => password_hash($password, PASSWORD_DEFAULT),
                        'role' => $role,
                        'active' => 1,
                    ]);
                    $r->getSession()->migrate(true);
                    $r->getSession()->set('user_id', $id);
                    $this->addFlash('success', 'Ton compte est créé. Bienvenue au club !');
                    return $this->redirectToRoute($r->getSession()->has('coach_invitation') ? 'coach_invite_landing' : ($role === 'coach' ? 'coach_dashboard' : 'home'));
                } catch (\Doctrine\DBAL\Exception\UniqueConstraintViolationException) {
                    $error = 'Cette adresse mail est déjà utilisée. Connecte-toi avec ton compte.';
                }
            }
        }
        return $this->render('register.html.twig', compact('error', 'name', 'email', 'role', 'invite'));
    }

    #[Route('/deconnexion', name: 'logout', methods: ['POST'])]
    public function logout(Request $r): Response
    {
        $pending = $r->getSession()->get('coach_invitation');
        $r->getSession()->invalidate();
        if (is_string($pending)) {
            $r->getSession()->set('coach_invitation', $pending);
        }
        $this->addFlash('signed_out', 'Tu es déconnecté de Fitensis.');
        return $this->redirectToRoute('login');
    }

    #[Route('/aide', name: 'fitensis_help', methods: ['GET'])]
    public function help(GymStore $store): Response
    {
        return $this->render('help.html.twig', ['signed_in' => (bool) $store->user()]);
    }

    #[Route('/health', methods: ['GET'])]
    public function health(): Response
    {
        return $this->json(['status' => 'ok', 'application' => 'Gym Symfony']);
    }
}
