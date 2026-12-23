<?php

namespace App\Command;

use App\Event\TransactionExportedEvent;
use App\Services\Exporter\ElasticsearchExporter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

#[AsCommand(name: 'app:export-transactions')]
class ExportTransactionsToElasticsearchCommand extends Command
{
    private ElasticsearchExporter $exporter;
    private EventDispatcherInterface $dispatcher;

    public function __construct(
        ElasticsearchExporter $exporter,
        EventDispatcherInterface $dispatcher,
    ) {
        $this->exporter = $exporter;
        $this->dispatcher = $dispatcher;

        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Export transactions to elasticsearch')
            ->setHelp('This command sends transactions in elasticsearch')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->dispatcher->addListener(
            TransactionExportedEvent::NAME,
            fn (TransactionExportedEvent $event) => $output->writeln(sprintf('Transaction <info>%s</info> exported', $event->getTransaction()->getId()))
        );

        $this->exporter->exportAllSync();
        $output->writeln('All done!');

        return self::SUCCESS;
    }
}
