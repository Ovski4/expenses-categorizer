<?php

namespace App\Form;

use App\Entity\BudgetLevel;
use App\Entity\SubCategory;
use App\Entity\TopCategory;
use App\Repository\TopCategoryRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @extends AbstractType<SubCategory>
 */
class SubCategoryType extends AbstractType
{
    private TranslatorInterface $translator;

    public function __construct(TranslatorInterface $translator)
    {
        $this->translator = $translator;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nameEn', null, ['label' => 'Name in English', 'label_attr' => ['class' => 'flag-en']])
            ->add('nameFr', null, ['label' => 'Name in French', 'label_attr' => ['class' => 'flag-fr']])
            ->add('topCategory', EntityType::class, [
                'class' => TopCategory::class,
                'query_builder' => fn (TopCategoryRepository $repository) => $repository->createSortedQueryBuilder(),
                'group_by' => function ($choice) {
                    return $this->translator->trans($choice->getTransactionType());
                },
            ])
            ->add('budgetLevel', EnumType::class, [
                'class' => BudgetLevel::class,
                'choice_label' => fn (BudgetLevel $level) => $level->getLabel(),
                'placeholder' => 'Choose a level',
                'help' => 'budget_level_help',
                'help_html' => true,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SubCategory::class,
        ]);
    }
}
