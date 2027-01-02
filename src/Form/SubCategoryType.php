<?php

namespace App\Form;

use App\Entity\SubCategory;
use App\Entity\TopCategory;
use App\Repository\TopCategoryRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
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
                'choice_attr' => fn (TopCategory $choice) => ['data-transaction-type' => $choice->getTransactionType()],
            ])
            ->add('fixed', ChoiceType::class, [
                'label' => 'Fixed or variable',
                'choices' => ['Fixed' => true, 'Variable' => false],
                'expanded' => true,
                'empty_data' => '0',
                'help' => 'Fixed when committed in advance: rent, subscriptions, salary. Variable when the amount depends on the month: groceries, outings.',
            ])
            ->add('essential', ChoiceType::class, [
                'label' => 'Essential or optional',
                'choices' => ['Essential' => true, 'Optional' => false],
                'expanded' => true,
                'empty_data' => '0',
                'help' => 'For expenses only. Essential when you cannot do without it, optional when you could do without it or postpone it.',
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
