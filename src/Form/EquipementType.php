<?php

namespace App\Form;

use App\Entity\Departement;
use App\Entity\Equipement;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class EquipementType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('codeInventaire', TextType::class, ['label' => 'Code inventaire', 'empty_data' => ''])
            ->add('designation', TextType::class, ['label' => 'Désignation', 'empty_data' => ''])
            ->add('marque', TextType::class, ['label' => 'Marque', 'required' => false])
            ->add('departement', EntityType::class, [
                'label' => 'Département',
                'class' => Departement::class,
                'choice_label' => 'nom',
                'placeholder' => 'Choisir un département',
            ])
            ->add('emplacement', TextType::class, ['label' => 'Emplacement', 'required' => false])
            ->add('dateMiseService', DateType::class, [
                'label' => 'Date de mise en service',
                'input' => 'datetime_immutable',
                'required' => false,
            ])
            ->add('etat', ChoiceType::class, [
                'label' => 'État',
                'choices' => array_combine(Equipement::ETATS, Equipement::ETATS),
                'empty_data' => '',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Equipement::class]);
    }
}
