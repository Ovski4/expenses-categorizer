<?php

namespace App\Form;

use App\Entity\Account;
use App\Entity\AccountType as AccountTypeEnum;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\CurrencyType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<Account>
 */
class AccountType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name')
            ->add('aliases', CollectionType::class, [
                'entry_type' => TextType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'delete_empty' => true,
                'attr' => ['class' => 'collection'],
            ])
            ->add('currency', CurrencyType::class, [
                'required' => true,
            ])
            ->add('type', EnumType::class, [
                'class' => AccountTypeEnum::class,
                'choice_label' => fn (AccountTypeEnum $type) => $type->getLabel(),
                'help' => 'Checking accounts and credit cards are in every graph. Savings and investments are only in the assets.',
            ])
            ->add('startingBalance', NumberType::class, [
                'scale' => 2,
                'html5' => true,
                'required' => false,
                'empty_data' => '0',
                'help' => 'What was in the account before its first transaction here. Leave 0 if you have its whole history.',
            ])
            ->add('openedAt', DateType::class, [
                'label' => 'Opening date',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
            ])
            ->add('closedAt', DateType::class, [
                'label' => 'Closing date',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'help' => 'The graphs only offer the accounts open during the displayed period. Leave empty if there is no limit.',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Account::class,
        ]);
    }
}
