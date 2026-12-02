<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\GymStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class PrivateBillingController extends AbstractController
{
    public function __construct(private readonly GymStore $store)
    {
    }

    #[Route('/administration/facturation-privee', name: 'fitensis_private_billing', methods: ['GET'])]
    public function index(): Response
    {
        // Explicit opt-in; even an administrator cannot access the page by default.
        if (getenv('FITENSIS_PRIVATE_BILLING') !== '1' || !$this->store->staff()) {
            throw $this->createNotFoundException();
        }
        $response = $this->render('coaching/private_billing.html.twig');
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        return $response;
    }
}
