<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A name in English and in French, shown in the language of the user.
 */
trait TranslatedNameTrait
{
    #[ORM\Column(type: 'string', length: 255)]
    #[Assert\NotBlank]
    protected ?string $nameEn = null;

    #[ORM\Column(type: 'string', length: 255)]
    #[Assert\NotBlank]
    protected ?string $nameFr = null;

    public function __toString()
    {
        return (string) $this->getName();
    }

    /**
     * The property holding the name in the language of the user, to sort or select it in queries.
     */
    public static function getNameField(): string
    {
        return 'fr' === \Locale::getPrimaryLanguage(\Locale::getDefault()) ? 'nameFr' : 'nameEn';
    }

    public function getName(): ?string
    {
        return $this->{self::getNameField()};
    }

    /**
     * Sets the same name in both languages.
     */
    public function setName(string $name): self
    {
        return $this->setNameEn($name)->setNameFr($name);
    }

    public function getNameEn(): ?string
    {
        return $this->nameEn;
    }

    public function setNameEn(?string $nameEn): self
    {
        $this->nameEn = $nameEn;

        return $this;
    }

    public function getNameFr(): ?string
    {
        return $this->nameFr;
    }

    public function setNameFr(?string $nameFr): self
    {
        $this->nameFr = $nameFr;

        return $this;
    }
}
