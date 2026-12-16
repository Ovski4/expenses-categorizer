<?php

namespace App\Services;

use Elasticsearch\Client;
use Elasticsearch\ClientBuilder;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

/**
 * The single place that builds Elasticsearch clients, so that tests can
 * replace it with one returning a fake client.
 *
 * A new client is built on each call rather than shared: a client remembers
 * the nodes it found dead and refuses to call them again for a while, which
 * would keep the long-running web socket server failing after Elasticsearch
 * is back up.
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
