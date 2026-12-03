<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Test-mode payment foundation only. No public controller calls this service.
 * Real payment, access enforcement, payouts and webhook reconciliation remain off.
 */
final class FitensisBillingSandbox
{
    public function __construct(private HttpClientInterface $http) {}

    public static function setting(string $name): string
    {
        return (string) ($_SERVER[$name] ?? $_ENV[$name] ?? getenv($name) ?: '');
    }

    public static function privateEnabled(): bool
    {
        return self::setting('FITENSIS_PRIVATE_BILLING') === '1';
    }

    public static function testEnabled(): bool
    {
        return self::setting('FITENSIS_BILLING_SANDBOX') === '1' && str_starts_with(self::setting('FITENSIS_STRIPE_TEST_SECRET'), 'sk_test_');
    }

    public static function quote(int $grossCents, int $commissionBasisPoints): array
    {
        if ($grossCents < 1 || $grossCents > 10000000 || $commissionBasisPoints < 0 || $commissionBasisPoints > 10000) {
            throw new \InvalidArgumentException('Montant ou commission invalide.');
        }
        $fee = intdiv($grossCents * $commissionBasisPoints + 5000, 10000);
        return ['gross_cents'=>$grossCents, 'fee_cents'=>$fee, 'coach_cents'=>$grossCents-$fee, 'currency'=>'eur'];
    }

    public static function parameters(string $kind, int $amount, ?int $commission, string $account, string $returnBase): array
    {
        self::quote($amount, 0);
        $base = rtrim($returnBase, '/');
        $url = parse_url($base);
        if (!is_array($url) || ($url['scheme']??'')!=='https' || empty($url['host']) || (isset($url['user']) || isset($url['pass'])) || isset($url['query']) || isset($url['fragment']) || !in_array($url['path']??'', ['', '/'], true)) {
            throw new \InvalidArgumentException('Une origine HTTPS de retour est nécessaire.');
        }
        $params = [
            'mode' => $kind==='subscription'?'subscription':'payment',
            'success_url' => $base.'/connexion',
            'cancel_url' => $base.'/connexion',
            'payment_method_types' => ['card'],
            'line_items' => [['quantity'=>1, 'price_data'=>[
                'currency'=>'eur','unit_amount'=>$amount,
                'product_data'=>['name'=>$kind==='subscription'?'Fitensis - abonnement mensuel (TEST)':'Fitensis - coaching (TEST)'],
            ]]],
            'metadata'=>['fitensis_sandbox'=>'1'],
        ];
        if ($kind==='subscription') {
            $params['line_items'][0]['price_data']['recurring']=['interval'=>'month'];
        } elseif ($kind==='coaching') {
            if ($commission===null || !preg_match('/^acct_[A-Za-z0-9]+$/D',$account)) throw new \InvalidArgumentException('Commission et compte Stripe Connect de test nécessaires.');
            $quote=self::quote($amount,$commission);
            $params['payment_intent_data']=['transfer_data'=>['destination'=>$account], 'application_fee_amount'=>$quote['fee_cents']];
        } else {
            throw new \InvalidArgumentException('Type de paiement inconnu.');
        }
        return $params;
    }

    public function createTestCheckout(string $secret, bool $enabled, array $parameters): string
    {
        if (!$enabled || !str_starts_with($secret,'sk_test_')) throw new \LogicException('Facturation désactivée. Seule une clé Stripe de test est autorisée.');
        $response=$this->http->request('POST','https://api.stripe.com/v1/checkout/sessions',[
            'auth_bearer'=>$secret,
            'headers'=>['Content-Type'=>'application/x-www-form-urlencoded','Idempotency-Key'=>bin2hex(random_bytes(24))],
            'body'=>http_build_query($parameters,'','&',PHP_QUERY_RFC3986),
            'max_redirects'=>0,'timeout'=>15,'max_duration'=>25,
        ]);
        $status=$response->getStatusCode();
        if ($status<200 || $status>=300) throw new \RuntimeException('Stripe test a refusé la demande (HTTP '.$status.').');
        $data=$response->toArray(false);
        $url=$data['url']??null;
        if (($data['livemode']??null)!==false || !is_string($url) || parse_url($url,PHP_URL_SCHEME)!=='https' || parse_url($url,PHP_URL_HOST)!=='checkout.stripe.com') throw new \RuntimeException('Réponse Checkout de test inattendue.');
        return $url;
    }
}
