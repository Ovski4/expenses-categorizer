<?php

namespace App\DataFixtures;

use Doctrine\Bundle\FixturesBundle\Loader\FixturesProvider;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Loads the "default" group when none is asked for, instead of every fixture: the demo data must be chosen.
 *
 * The decorated service does not exist in production.
 */
#[AsDecorator('doctrine.fixtures.provider', onInvalid: ContainerInterface::IGNORE_ON_INVALID_REFERENCE)]
class DefaultGroupFixturesProvider implements FixturesProvider
{
    public const DEFAULT_GROUP = 'default';

    public function __construct(private readonly FixturesProvider $inner)
    {
    }

    public function getFixtures(array $groups = []): array
    {
        return $this->inner->getFixtures($groups ?: [self::DEFAULT_GROUP]);
    }
}
