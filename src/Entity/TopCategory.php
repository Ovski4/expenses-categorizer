<?php

namespace App\Entity;

use App\Repository\TopCategoryRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

#[ORM\Entity(repositoryClass: TopCategoryRepository::class)]
#[ORM\UniqueConstraint(name: 'top_category_unique', columns: ['name_en', 'transaction_type'])]
#[ORM\UniqueConstraint(name: 'top_category_fr_unique', columns: ['name_fr', 'transaction_type'])]
#[UniqueEntity(fields: ['nameEn', 'transactionType'])]
#[UniqueEntity(fields: ['nameFr', 'transactionType'])]
class TopCategory
{
    use TranslatedNameTrait;

    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    protected ?string $id = null;

    /**
     * @var Collection<int, SubCategory>
     */
    #[ORM\OneToMany(targetEntity: SubCategory::class, mappedBy: 'topCategory')]
    protected $subCategories;

    #[ORM\Column(type: 'string', length: 255)]
    protected ?string $transactionType = null;

    /**
     * For money moved between accounts, which is neither spent nor received.
     */
    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    protected bool $excludedFromGraphs = false;

    public function __construct()
    {
        $this->subCategories = new ArrayCollection();
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    /**
     * @return Collection<int, SubCategory>
     */
    public function getSubCategories(): Collection
    {
        return $this->subCategories;
    }

    public function addSubCategory(SubCategory $subCategory): self
    {
        if (!$this->subCategories->contains($subCategory)) {
            $this->subCategories[] = $subCategory;
            $subCategory->setTopCategory($this);
        }

        return $this;
    }

    public function removeSubCategory(SubCategory $subCategory): self
    {
        if ($this->subCategories->contains($subCategory)) {
            $this->subCategories->removeElement($subCategory);
            // set the owning side to null (unless already changed)
            if ($subCategory->getTopCategory() === $this) {
                $subCategory->setTopCategory(null);
            }
        }

        return $this;
    }

    public function getTransactionType(): ?string
    {
        return $this->transactionType;
    }

    public function setTransactionType(string $transactionType): self
    {
        if (!in_array($transactionType, TransactionType::getAll())) {
            throw new \Exception(sprintf('Invalid transaction type %s', $transactionType));
        }

        $this->transactionType = $transactionType;

        // Expenses and revenues do not have the same levels
        foreach ($this->subCategories as $subCategory) {
            if (!$subCategory->isBudgetLevelLogical()) {
                $subCategory->setBudgetLevel(BudgetLevel::getDefault($transactionType));
            }
        }

        return $this;
    }

    public function isExcludedFromGraphs(): bool
    {
        return $this->excludedFromGraphs;
    }

    public function setExcludedFromGraphs(bool $excludedFromGraphs): self
    {
        $this->excludedFromGraphs = $excludedFromGraphs;

        return $this;
    }
}
