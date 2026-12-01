<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\FitensisBillingSandbox;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputInterface,InputOption};
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name:'app:billing:sandbox',description:'Prépare les paiements Fitensis exclusivement en mode test, hors de l’interface publique.')]
final class BillingSandboxCommand extends Command
{
    public function __construct(private FitensisBillingSandbox $sandbox) {parent::__construct();}

    protected function configure(): void
    {
        $this->addOption('type',null,InputOption::VALUE_REQUIRED,'subscription ou coaching','subscription')
            ->addOption('amount-cents',null,InputOption::VALUE_REQUIRED,'Montant de test en centimes')
            ->addOption('commission-bps',null,InputOption::VALUE_REQUIRED,'Commission de test en points de base (100 = 1 %)')
            ->addOption('coach-account',null,InputOption::VALUE_REQUIRED,'Compte Stripe Connect de test','')
            ->addOption('return-url',null,InputOption::VALUE_REQUIRED,'Origine HTTPS de Fitensis')
            ->addOption('create',null,InputOption::VALUE_NONE,'Crée une session Checkout de test; sinon simulation locale uniquement');
    }

    private function integer(mixed $value): int
    {
        if (!is_string($value) || !preg_match('/^\d{1,8}$/D',$value)) throw new \InvalidArgumentException('Saisis un montant entier en centimes / points de base.');
        return (int)$value;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io=new SymfonyStyle($input,$output);
        try {
            $kind=$input->getOption('type');
            if (!in_array($kind,['subscription','coaching'],true)) throw new \InvalidArgumentException('Type invalide.');
            $amount=$this->integer($input->getOption('amount-cents'));
            $commission=$kind==='coaching'?$this->integer($input->getOption('commission-bps')):0;
            $quote=FitensisBillingSandbox::quote($amount,$commission);
            $io->writeln('Montant de test : '.$quote['gross_cents'].' centimes.');
            if ($kind==='coaching') $io->writeln('Commission Fitensis : '.$quote['fee_cents'].' centimes ; part coach avant frais du prestataire : '.$quote['coach_cents'].' centimes.');
            if (!$input->getOption('create')) {$io->note('Simulation uniquement : aucun appel Stripe, aucune transaction.'); return Command::SUCCESS;}
            $enabled=($_SERVER['FITENSIS_BILLING_SANDBOX']??$_ENV['FITENSIS_BILLING_SANDBOX']??getenv('FITENSIS_BILLING_SANDBOX'))==='1';
            $secret=(string)($_SERVER['FITENSIS_STRIPE_TEST_SECRET']??$_ENV['FITENSIS_STRIPE_TEST_SECRET']??getenv('FITENSIS_STRIPE_TEST_SECRET'));
            if (!$enabled || !str_starts_with($secret,'sk_test_')) throw new \LogicException('Sandbox désactivée ou clé de test absente.');
            $params=FitensisBillingSandbox::parameters($kind,$amount,$commission,(string)$input->getOption('coach-account'),(string)$input->getOption('return-url'));
            $url=$this->sandbox->createTestCheckout($secret,$enabled,$params);
            $io->success('Session de test uniquement. Aucun abonnement applicatif ou réservation réelle n’est activé.');
            $io->writeln($url);
            return Command::SUCCESS;
        } catch (\InvalidArgumentException|\LogicException $e) {
            $io->error($e->getMessage()); return Command::FAILURE;
        } catch (\Throwable) {
            // Avoid exposing API credentials or provider response bodies in logs.
            $io->error('Impossible de créer la session Stripe de test. Vérifie la configuration sandbox.'); return Command::FAILURE;
        }
    }
}
