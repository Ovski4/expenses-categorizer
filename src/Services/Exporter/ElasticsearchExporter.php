<?php

namespace App\Services\Exporter;

use App\Entity\Transaction;
use App\Event\TransactionExportedEvent;
use App\Event\TransactionsExportedEvent;
use App\Event\TransactionsExportingEvent;
use App\Services\ConnectionKeeper;
use App\Services\ElasticsearchClientFactory;
use Doctrine\ORM\EntityManagerInterface;
use Elasticsearch\Client;
use React\EventLoop\LoopInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

class ElasticsearchExporter
{
    private const BATCH_SIZE = 500;

    private string $elasticsearchIndex;
    private EntityManagerInterface $entityManager;

    /**
     * @var Client
     */
    private $client;
    private EventDispatcherInterface $dispatcher;
    private ConnectionKeeper $connectionKeeper;
    private ElasticsearchClientFactory $clientFactory;

    public function __construct(
        EventDispatcherInterface $dispatcher,
        EntityManagerInterface $entityManager,
        ParameterBagInterface $params,
        ConnectionKeeper $connectionKeeper,
        ElasticsearchClientFactory $clientFactory,
    ) {
        $this->elasticsearchIndex = $params->get('app.elasticsearch_index');
        $this->entityManager = $entityManager;
        $this->dispatcher = $dispatcher;
        $this->connectionKeeper = $connectionKeeper;
        $this->clientFactory = $clientFactory;
    }

    /**
     * Sends the transactions in a single request.
     *
     * @param Transaction[] $transactions
     */
    private function exportBatch(array $transactions): void
    {
        $body = [];

        foreach ($transactions as $transaction) {
            $document = $transaction->toArray();
            unset($document['id']);

            $body[] = ['index' => ['_index' => $this->elasticsearchIndex, '_id' => (string) $transaction->getId()]];
            $body[] = $document;
        }

        $response = $this->client->bulk(['body' => $body]);
        $error = null;

        // A bulk request succeeds even when some documents are rejected. There is
        // one item per document, in the order they were sent.
        foreach (array_values($transactions) as $position => $transaction) {
            $item = $response['items'][$position]['index'] ?? [];

            if (!in_array($item['result'] ?? null, ['created', 'updated'], true)) {
                $error ??= 'Error creating or updating transaction'
                    .(isset($item['error']['reason']) ? ': '.$item['error']['reason'] : '');

                continue;
            }

            $this->dispatcher->dispatch(
                new TransactionExportedEvent($transaction, $item),
                TransactionExportedEvent::NAME
            );
        }

        if (null !== $error) {
            throw new \Exception($error);
        }
    }

    public function exportAllSync(): void
    {
        $this->client = $this->clientFactory->create();
        $this->createIndexIfNotExists();

        $transactions = $this->entityManager
            ->getRepository(Transaction::class)
            ->findBy(['toSyncInElasticsearch' => true])
        ;

        $this->dispatcher->dispatch(
            new TransactionsExportingEvent(count($transactions)),
            TransactionsExportingEvent::NAME
        );

        foreach (array_chunk($transactions, self::BATCH_SIZE) as $batch) {
            $this->exportBatch($batch);
        }

        $this->dispatcher->dispatch(
            new TransactionsExportedEvent(),
            TransactionsExportedEvent::NAME
        );
    }

    /**
     * @param Transaction[]           $transactions
     * @param array<string, \Closure> $listeners
     */
    public function exportInNextTick(LoopInterface $loop, array $transactions, array $listeners): void
    {
        $loop->futureTick(function () use ($loop, $transactions, $listeners) {
            if (count($transactions) > 0) {
                $this->exportBatch(array_splice($transactions, 0, self::BATCH_SIZE));
                $this->exportInNextTick($loop, $transactions, $listeners);
            } else {
                $this->dispatcher->dispatch(
                    new TransactionsExportedEvent(),
                    TransactionsExportedEvent::NAME
                );

                foreach ($listeners as $eventName => $listener) {
                    $this->dispatcher->removeListener($eventName, $listener);
                }
            }
        });
    }

    /**
     * @param array<string, \Closure> $listeners
     */
    public function exportAllAsync(LoopInterface $loop, array $listeners): void
    {
        $this->client = $this->clientFactory->create();
        $this->createIndexIfNotExists();

        $this->connectionKeeper->keepAlive();
        $this->entityManager->clear();

        $transactions = $this->entityManager
            ->getRepository(Transaction::class)
            ->findBy(['toSyncInElasticsearch' => true])
        ;

        $this->dispatcher->dispatch(
            new TransactionsExportingEvent(count($transactions)),
            TransactionsExportingEvent::NAME
        );

        $this->exportInNextTick($loop, $transactions, $listeners);
    }

    private function createIndexIfNotExists(): void
    {
        $indexParams['index'] = $this->elasticsearchIndex;
        if ($this->client->indices()->exists($indexParams)) {
            return;
        }

        $params = [
            'index' => $this->elasticsearchIndex,
            'body' => [
                'mappings' => [
                    'properties' => [
                        'label' => [
                            'type' => 'text',
                        ],
                        'created_at' => [
                            'type' => 'date',
                        ],
                        'account' => [
                            'type' => 'keyword',
                        ],
                        'sub_category' => [
                            'type' => 'keyword',
                        ],
                        'top_category' => [
                            'type' => 'keyword',
                        ],
                        'currency' => [
                            'type' => 'keyword',
                        ],
                        'type' => [
                            'type' => 'keyword',
                        ],
                        'amount' => [
                            'type' => 'float',
                        ],
                    ],
                ],
            ],
        ];

        $this->client->indices()->create($params);
    }
}
