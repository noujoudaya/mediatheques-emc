<?php

namespace App\Command;

use App\Service\ReservationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/** À planifier chaque nuit (cron) : docker compose exec php bin/console app:reservations:expire */
#[AsCommand(name: 'app:reservations:expire', description: 'Expire les mises de côté non retirées à temps et sert le suivant dans la file.')]
final class ExpireReservationsCommand extends Command
{
    public function __construct(private readonly ReservationService $reservations)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $count = $this->reservations->expireOverdueHolds();
        (new SymfonyStyle($input, $output))->success(sprintf('%d réservation(s) expirée(s).', $count));

        return Command::SUCCESS;
    }
}
