<?php

namespace App\Services\Exporter;

use App\Entity\Transaction;
use App\Event\TransactionExportedEvent;
use App\Event\TransactionsExportedEvent;
use App\Services\ElasticsearchClientFactory;
use Doctrine\ORM\EntityManagerInterface;
use Elasticsearch\Client;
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
    private ElasticsearchClientFactory $clientFactory;

    public function __construct(
        EventDispatcherInterface $dispatcher,
        EntityManagerInterface $entityManager,
        ParameterBagInterface $params,
        ElasticsearchClientFactory $clientFactory,
    ) {
        $this->elasticsearchIndex = $params->get('app.elasticsearch_index');
        $this->entityManager = $entityManager;
        $this->dispatcher = $dispatcher;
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

        foreach (array_chunk($transactions, self::BATCH_SIZE) as $batch) {
            $this->exportBatch($batch);
        }

        $this->dispatcher->dispatch(
            new TransactionsExportedEvent(),
            TransactionsExportedEvent::NAME
        );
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
