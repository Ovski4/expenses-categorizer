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
                'empty_data' => '0',
                'help' => 'Fixed when a contract or the law commits you to pay, even if the amount changes: rent, power, subscriptions, taxes. Variable when you decide each time: groceries, outings. A revenue is fixed when it comes in regularly, like a salary.',
            ])
            ->add('essential', ChoiceType::class, [
                'label' => 'Essential or optional',
                'choices' => ['Essential' => true, 'Optional' => false],
                'empty_data' => '0',
                'help' => 'For expenses only. Essential for a basic need, to keep your home, car or schooling, or when the law requires it. Optional when you could do without it or postpone it.',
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
