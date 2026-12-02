<?php

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Appelée au démarrage du conteneur php : charge les données de démonstration
 * seulement si la base ne contient encore aucun compte. Un redémarrage n'efface donc rien.
 */
#[AsCommand(name: 'app:fixtures:load-if-empty', description: 'Charge les données de démonstration si la base est vide.')]
final class LoadFixturesIfEmptyCommand extends Command
{
    public function __construct(private readonly Connection $connection)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if ((int) $this->connection->fetchOne('SELECT COUNT(*) FROM `user`') > 0) {
            $io->note('Base déjà remplie : données de démonstration conservées.');

            return Command::SUCCESS;
        }

        $io->text('Base vide : chargement des données de démonstration...');
        $load = new ArrayInput(['command' => 'doctrine:fixtures:load']);
        $load->setInteractive(false);

        return $this->getApplication()->doRun($load, $output);
    }
}
