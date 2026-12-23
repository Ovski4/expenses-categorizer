<?php

namespace App\Entity;

use App\Repository\TransactionRepository;
use App\Validator\Constraints\TransactionSubCategoryIsLogicalConstraint;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Doctrine\UuidGenerator;
use Symfony\Contracts\Translation\TranslatorInterface;

#[ORM\Entity(repositoryClass: TransactionRepository::class)]
#[ORM\Index(name: 'transaction_balance', columns: ['account_id', 'created_at', 'amount'])]
#[ORM\HasLifecycleCallbacks]
#[TransactionSubCategoryIsLogicalConstraint]
class Transaction
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UuidGenerator::class)]
    protected ?string $id = null;

    #[ORM\Column(type: 'string', length: 255)]
    protected ?string $label = null;

    #[ORM\Column(type: 'float')]
    protected ?float $amount = null;

    #[ORM\Column(type: 'boolean', options: ['default' => 1])]
    protected bool $toSyncInElasticsearch;

    #[ORM\Column(type: 'boolean', options: ['default' => 0])]
    protected bool $categorizedManually = false;

    #[ORM\Column(type: 'datetime')]
    protected ?\DateTime $createdAt = null;

    #[ORM\ManyToOne(targetEntity: Account::class)]
    protected ?Account $account = null;

    #[ORM\ManyToOne(targetEntity: SubCategory::class, inversedBy: 'transactions')]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    protected ?SubCategory $subCategory = null;

    /**
     * @var Collection<int, Tag>
     */
    #[ORM\ManyToMany(targetEntity: Tag::class, mappedBy: 'transactions')]
    protected Collection $tags;

    public function __construct()
    {
        $this->toSyncInElasticsearch = true;
        $this->tags = new ArrayCollection();
    }

    /**
     * Prevent a wrong subCategory to be set.
     */
    #[ORM\PrePersist]
    #[ORM\PreUpdate]
    public function checkSubCategory(): void
    {
        if (null !== $this->subCategory) {
            if ($this->subCategory->getTransactionType() !== $this->getType()) {
                throw new \Exception(sprintf('Invalid sub category transaction type (%s) for transaction %s with amount %s', $this->getType(), $this->id, $this->amount));
            }
        }
    }

    public function __toString()
    {
        return sprintf(
            '%s ; %s ; %s',
            $this->label,
            $this->amount,
            $this->createdAt->format('Y-m-d')
        );
    }

    /**
     * Without a translator the data is meant for Elasticsearch, where categories are always in English.
     *
     * @return array<string, mixed>
     */
    public function toArray(?TranslatorInterface $translator = null): array
    {
        $array = [
            'id' => $this->id,
            'label' => $this->label,
            'currency' => $this->account->getCurrency(),
            'account' => $this->account->getName(),
            'created_at' => $this->createdAt->format('c'),
            'amount' => $this->amount,
            'type' => $this->getType(),
        ];

        if (null !== $translator) {
            $array['type'] = $translator->trans($this->getType());
        }

        if (null != $this->getSubCategory()) {
            $subCategory = $this->getSubCategory();
            $topCategory = $subCategory->getTopCategory();
            $array['sub_category'] = null !== $translator ? $subCategory->getName() : $subCategory->getNameEn();
            $array['top_category'] = null !== $translator ? $topCategory->getName() : $topCategory->getNameEn();
        }

        return $array;
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function setLabel(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    public function getType(): ?string
    {
        return $this->amount > 0 ? TransactionType::REVENUES : TransactionType::EXPENSES;
    }

    public function getAmount(): ?float
    {
        return $this->amount;
    }

    public function setAmount(float $amount): self
    {
        $this->amount = $amount;

        return $this;
    }

    public function getCreatedAt(): ?\DateTime
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTime $createdAt): self
    {
        $createdAt->setTime(0, 0, 0);
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getAccount(): ?Account
    {
        return $this->account;
    }

    public function setAccount(Account $account): self
    {
        $this->account = $account;

        return $this;
    }

    public function getSubCategory(): ?SubCategory
    {
        return $this->subCategory;
    }

    public function setSubCategory(?SubCategory $subCategory): self
    {
        $this->subCategory = $subCategory;

        return $this;
    }

    public function isCategorized(): ?bool
    {
        return null !== $this->subCategory;
    }

    public function getToSyncInElasticsearch(): ?bool
    {
        return $this->toSyncInElasticsearch;
    }

    public function setToSyncInElasticsearch(bool $toSyncInElasticsearch): self
    {
        $this->toSyncInElasticsearch = $toSyncInElasticsearch;

        return $this;
    }

    public function isCategorizedManually(): ?bool
    {
        return $this->categorizedManually;
    }

    public function setCategorizedManually(bool $categorizedManually): self
    {
        $this->categorizedManually = $categorizedManually;

        return $this;
    }

    /**
     * @return Collection<int, Tag>
     */
    public function getTags(): Collection
    {
        return $this->tags;
    }

    public function addTag(Tag $tag): self
    {
        if (!$this->tags->contains($tag)) {
            $this->tags->add($tag);
            $tag->addTransaction($this);
        }

        return $this;
    }

    public function removeTag(Tag $tag): self
    {
        if ($this->tags->removeElement($tag)) {
            $tag->removeTransaction($this);
        }

        return $this;
    }
}
