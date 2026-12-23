<?php

namespace App\Services;

use Elasticsearch\Client;
use Elasticsearch\ClientBuilder;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

/**
 * The single place that builds Elasticsearch clients, so that tests can
 * replace it with one returning a fake client.
 */
class ElasticsearchClientFactory
{
    private string $elasticsearchHost;

    public function __construct(ParameterBagInterface $params)
    {
        $this->elasticsearchHost = $params->get('app.elasticsearch_host');
    }

    public function create(): Client
    {
        return ClientBuilder::create()->setHosts([$this->elasticsearchHost])->build();
    }
}
