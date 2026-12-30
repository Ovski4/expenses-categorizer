<?php

namespace App\Entity;

use App\Repository\SubCategoryRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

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
     * Set along with the top category, unless it was chosen before.
     */
    #[ORM\Column(type: 'string', length: 20, enumType: BudgetLevel::class)]
    #[Assert\NotNull]
    #[Assert\Expression('this.isBudgetLevelLogical()', message: 'sub_category.budget_level_is_logical')]
    protected ?BudgetLevel $budgetLevel = null;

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
        $transactionType = $topCategory?->getTransactionType();

        if (null !== $transactionType) {
            $this->budgetLevel ??= BudgetLevel::getDefault($transactionType);
        }

        return $this;
    }

    public function getBudgetLevel(): ?BudgetLevel
    {
        return $this->budgetLevel;
    }

    public function setBudgetLevel(?BudgetLevel $budgetLevel): self
    {
        $this->budgetLevel = $budgetLevel;

        return $this;
    }

    public function isBudgetLevelLogical(): bool
    {
        $transactionType = $this->topCategory?->getTransactionType();

        return null === $this->budgetLevel || null === $transactionType || $this->budgetLevel->isAllowedFor($transactionType);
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
