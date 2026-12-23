<?php

namespace App\Tests\Repository;

use App\Entity\Account;
use App\Exception\AccountNotFoundException;
use App\Repository\AccountRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class AccountRepositoryTest extends KernelTestCase
{
    private AccountRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $manager = static::getContainer()->get(EntityManagerInterface::class);
        $this->repository = static::getContainer()->get(AccountRepository::class);

        foreach (['Alias test A' => ['LIVRET', 'JOINT 1'], 'Alias test B' => ['LIVRET BLEU'], 'Alias test C' => []] as $name => $aliases) {
            $manager->persist((new Account())->setName($name)->setCurrency('EUR')->setAliases($aliases));
        }

        $manager->flush();
    }

    public function testAnAccountIsFoundByItsNameOrOneOfItsAliases(): void
    {
        // LIVRET is also a part of the alias of another account
        $this->assertSame('Alias test A', $this->repository->findByAliasOrName('LIVRET')->getName());
        $this->assertSame('Alias test A', $this->repository->findByAliasOrName('JOINT 1')->getName());
        $this->assertSame('Alias test B', $this->repository->findByAliasOrName('LIVRET BLEU')->getName());
        $this->assertSame('Alias test C', $this->repository->findByAliasOrName('Alias test C')->getName());
    }

    public function testAPartOfAnAliasIsNotEnough(): void
    {
        $this->expectException(AccountNotFoundException::class);

        $this->repository->findByAliasOrName('BLEU');
    }
}
