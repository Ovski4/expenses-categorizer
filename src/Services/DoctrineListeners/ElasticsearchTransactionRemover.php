<?php

namespace App\Services\DoctrineListeners;

use App\Entity\Transaction;
use App\Services\ElasticsearchClientFactory;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Elasticsearch\Common\Exceptions\Missing404Exception;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

class ElasticsearchTransactionRemover
{
    private string $elasticsearchIndex;
    private ElasticsearchClientFactory $clientFactory;

    public function __construct(ParameterBagInterface $params, ElasticsearchClientFactory $clientFactory)
    {
        $this->clientFactory = $clientFactory;
        $this->elasticsearchIndex = $params->get('app.elasticsearch_index');
    }

    public function remove(Transaction $transaction, PreRemoveEventArgs $event): void
    {
        $client = $this->clientFactory->create();

        $params = [
            'index' => $this->elasticsearchIndex,
            'id' => $transaction->getId(),
        ];

        try {
            $client->delete($params);
        } catch (Missing404Exception $e) {
            // if the transaction was never exported in elasticsearch and therefore does not exist, it's fine
        }
    }
}
