<?php

namespace App\Form;

use App\Entity\TopCategory;
use App\Entity\TransactionType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<TopCategory>
 */
class TopCategoryType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $choices = [];
        foreach (TransactionType::getAll() as $transactionType) {
            $choices[$transactionType] = $transactionType;
        }

        $builder
            ->add('nameEn', null, ['label' => 'Name in English', 'label_attr' => ['class' => 'flag-en']])
            ->add('nameFr', null, ['label' => 'Name in French', 'label_attr' => ['class' => 'flag-fr']])
            ->add('transactionType', ChoiceType::class, [
                'choices' => $choices,
            ])
            ->add('excludedFromGraphs', null, [
                'help' => 'For money moved between your accounts, which is neither spent nor received.',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TopCategory::class,
        ]);
    }
}
