<?php

namespace App\Entity;

use App\Repository\AccountRepository;
use App\Validator\Constraints\AccountAliasesAreUniqueConstraint;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Doctrine\UuidGenerator;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: AccountRepository::class)]
#[UniqueEntity('name')]
#[AccountAliasesAreUniqueConstraint]
class Account
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UuidGenerator::class)]
    protected ?string $id = null;

    #[ORM\Column(type: 'string', length: 255, unique: true)]
    protected ?string $name = null;

    /**
     * @var array<int, string>
     */
    #[ORM\Column(type: 'simple_array', nullable: true)]
    #[Assert\Unique(message: 'There are duplicated aliases')]
    protected array $aliases = [];

    #[ORM\Column(type: 'string', length: 3)]
    protected ?string $currency = null;

    #[ORM\Column(type: 'string', length: 20, enumType: AccountType::class, options: ['default' => 'checking'])]
    protected AccountType $type = AccountType::Checking;

    /**
     * What was in the account before its first transaction.
     */
    #[ORM\Column(type: 'float', options: ['default' => 0])]
    protected float $startingBalance = 0.0;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    protected ?\DateTimeImmutable $openedAt = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    #[Assert\GreaterThanOrEqual(propertyPath: 'openedAt', message: 'account.closed_before_opened')]
    protected ?\DateTimeImmutable $closedAt = null;

    public function __toString()
    {
        return $this->name;
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    /**
     * @return array<int, string>|null
     */
    public function getAliases(): ?array
    {
        return $this->aliases;
    }

    /**
     * @param array<int, string>|null $aliases
     */
    public function setAliases(?array $aliases): self
    {
        $this->aliases = $aliases;

        return $this;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): self
    {
        $this->currency = $currency;

        return $this;
    }

    public function getType(): AccountType
    {
        return $this->type;
    }

    public function setType(AccountType $type): self
    {
        $this->type = $type;

        return $this;
    }

    public function getStartingBalance(): float
    {
        return $this->startingBalance;
    }

    public function setStartingBalance(float $startingBalance): self
    {
        $this->startingBalance = $startingBalance;

        return $this;
    }

    public function getOpenedAt(): ?\DateTimeImmutable
    {
        return $this->openedAt;
    }

    public function setOpenedAt(?\DateTimeImmutable $openedAt): self
    {
        $this->openedAt = $openedAt;

        return $this;
    }

    public function getClosedAt(): ?\DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function setClosedAt(?\DateTimeImmutable $closedAt): self
    {
        $this->closedAt = $closedAt;

        return $this;
    }

    /**
     * Whether the account was open for at least one day of the period. A missing date is no limit.
     */
    public function isOpenBetween(\DateTimeInterface $from, \DateTimeInterface $to): bool
    {
        return (null === $this->openedAt || $this->openedAt <= $to)
            && (null === $this->closedAt || $this->closedAt >= $from);
    }
}
