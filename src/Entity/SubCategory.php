<?php

namespace App\Entity;

use App\Repository\SubCategoryRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

#[ORM\Entity(repositoryClass: SubCategoryRepository::class)]
#[ORM\UniqueConstraint(name: 'sub_category_unique', columns: ['name_en', 'top_category_id'])]
#[ORM\UniqueConstraint(name: 'sub_category_fr_unique', columns: ['name_fr', 'top_category_id'])]
#[UniqueEntity(fields: ['nameEn', 'topCategory'])]
#[UniqueEntity(fields: ['nameFr', 'topCategory'])]
class SubCategory
{
    use TranslatedNameTrait;

    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    protected ?string $id = null;

    #[ORM\ManyToOne(targetEntity: TopCategory::class, inversedBy: 'subCategories')]
    #[ORM\JoinColumn(nullable: false)]
    protected ?TopCategory $topCategory = null;

    /**
     * A contract or the law commits to pay it, even if the amount changes, or it is received regularly. Variable otherwise.
     */
    #[ORM\Column(type: 'boolean')]
    protected bool $fixed = false;

    /**
     * Meets a basic need, maintains the current situation or is required by law. Optional otherwise. Means nothing for a revenue.
     */
    #[ORM\Column(type: 'boolean')]
    protected bool $essential = false;

    /**
     * @var Collection<int, Transaction>
     */
    #[ORM\OneToMany(targetEntity: Transaction::class, mappedBy: 'subCategory')]
    protected $transactions;

    /**
     * @var Collection<int, SubCategoryTransactionRule>
     */
    #[ORM\OneToMany(targetEntity: SubCategoryTransactionRule::class, mappedBy: 'subCategory')]
    protected $subCategoryTransactionRules;

    public function __construct()
    {
        $this->transactions = new ArrayCollection();
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function getTransactionType(): ?string
    {
        return $this->getTopCategory()->getTransactionType();
    }

    public function getTopCategory(): ?TopCategory
    {
        return $this->topCategory;
    }

    public function setTopCategory(?TopCategory $topCategory): self
    {
        $this->topCategory = $topCategory;

        return $this;
    }

    public function isFixed(): bool
    {
        return $this->fixed;
    }

    public function setFixed(bool $fixed): self
    {
        $this->fixed = $fixed;

        return $this;
    }

    public function isEssential(): bool
    {
        return $this->essential;
    }

    public function setEssential(bool $essential): self
    {
        $this->essential = $essential;

        return $this;
    }

    /**
     * @return Collection<int, Transaction>
     */
    public function getTransactions(): Collection
    {
        return $this->transactions;
    }

    public function addTransaction(Transaction $transaction): self
    {
        if (!$this->transactions->contains($transaction)) {
            $this->transactions[] = $transaction;
            $transaction->setSubCategory($this);
        }

        return $this;
    }

    public function removeTransaction(Transaction $transaction): self
    {
        if ($this->transactions->contains($transaction)) {
            $this->transactions->removeElement($transaction);
            // set the owning side to null (unless already changed)
            if ($transaction->getSubCategory() === $this) {
                $transaction->setSubCategory(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, SubCategoryTransactionRule>
     */
    public function getSubCategoryTransactionRules(): Collection
    {
        return $this->subCategoryTransactionRules;
    }

    public function addSubCategoryTransactionRule(SubCategoryTransactionRule $subCategoryTransactionRule): self
    {
        if (!$this->subCategoryTransactionRules->contains($subCategoryTransactionRule)) {
            $this->subCategoryTransactionRules[] = $subCategoryTransactionRule;
            $subCategoryTransactionRule->setSubCategory($this);
        }

        return $this;
    }

    public function removeSubCategoryTransactionRule(SubCategoryTransactionRule $subCategoryTransactionRule): self
    {
        if ($this->subCategoryTransactionRules->contains($subCategoryTransactionRule)) {
            $this->subCategoryTransactionRules->removeElement($subCategoryTransactionRule);
            // set the owning side to null (unless already changed)
            if ($subCategoryTransactionRule->getSubCategory() === $this) {
                $subCategoryTransactionRule->setSubCategory(null);
            }
        }

        return $this;
    }
}
