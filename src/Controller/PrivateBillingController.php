<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\{GymStore, FitensisBillingSandbox};
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response, RedirectResponse};
use Symfony\Component\Routing\Attribute\Route;

final class PrivateBillingController extends AbstractController
{
    public function __construct(private readonly GymStore $store, private readonly FitensisBillingSandbox $sandbox) {}

    #[Route('/administration/facturation-privee', name: 'fitensis_private_billing', methods: ['GET','POST'])]
    public function index(Request $request): Response
    {
        if (!FitensisBillingSandbox::privateEnabled() || !$this->store->staff()) {
            throw $this->createNotFoundException();
        }
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('gym', $request->request->getString('_token'))) throw $this->createAccessDeniedException();
            if (!FitensisBillingSandbox::testEnabled()) throw $this->createNotFoundException();
            try {
                $kind = $request->request->getString('kind');
                $amount = $request->request->getString('amount_cents');
                $commission = $request->request->getString('commission_bps');
                if (!preg_match('/^\d{1,8}$/D', $amount) || ($kind === 'coaching' && !preg_match('/^\d{1,5}$/D', $commission))) throw new \InvalidArgumentException('Montants de test invalides.');
                $base = FitensisBillingSandbox::setting('FITENSIS_STRIPE_RETURN_ORIGIN');
                $params = FitensisBillingSandbox::parameters($kind, (int)$amount, $kind === 'coaching' ? (int)$commission : null, FitensisBillingSandbox::setting('FITENSIS_STRIPE_TEST_COACH_ACCOUNT'), $base);
                // The origin is explicitly configured, never taken from the HTTP Host or form.
                $params['success_url'] = rtrim($base,'/').'/administration/facturation-privee?retour=1';
                $params['cancel_url'] = rtrim($base,'/').'/administration/facturation-privee?annule=1';
                $url = $this->sandbox->createTestCheckout(FitensisBillingSandbox::setting('FITENSIS_STRIPE_TEST_SECRET'), true, $params);
                return new RedirectResponse($url, 303, ['Cache-Control'=>'private, no-store', 'X-Robots-Tag'=>'noindex, nofollow']);
            } catch (\InvalidArgumentException|\LogicException $e) {
                $this->addFlash('error', $e->getMessage());
            } catch (\Throwable) {
                $this->addFlash('error', 'Impossible de créer le Checkout de test. Vérifie la configuration Stripe.');
            }
            return $this->redirectToRoute('fitensis_private_billing', [], 303);
        }
        $response = $this->render('coaching/private_billing.html.twig', [
            'testEnabled'=>FitensisBillingSandbox::testEnabled(),
            'returned'=>$request->query->getBoolean('retour'),
            'cancelled'=>$request->query->getBoolean('annule'),
            'connectConfigured'=>preg_match('/^acct_[A-Za-z0-9]+$/D', FitensisBillingSandbox::setting('FITENSIS_STRIPE_TEST_COACH_ACCOUNT')) === 1,
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        return $response;
    }
}
