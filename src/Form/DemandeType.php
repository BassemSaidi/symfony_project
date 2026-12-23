<?php

namespace App\Form;

use App\Entity\Categorie;
use App\Entity\Equipement;
use App\Entity\Intervention;
use App\Enum\Priorite;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class DemandeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('titre', TextType::class, ['label' => 'Titre', 'empty_data' => ''])
            ->add('description', TextareaType::class, [
                'label' => 'Description du problème',
                'empty_data' => '',
                'attr' => ['rows' => 5],
            ])
            ->add('categorie', EntityType::class, [
                'label' => 'Catégorie',
                'class' => Categorie::class,
                'choice_label' => 'libelle',
                'placeholder' => 'Choisir une catégorie',
            ])
            ->add('equipement', EntityType::class, [
                'label' => 'Équipement concerné',
                'class' => Equipement::class,
                'choice_label' => static fn (Equipement $e): string => $e->getCodeInventaire().' — '.$e->getDesignation(),
                'group_by' => 'departement.nom',
                'required' => false,
                'placeholder' => 'Aucun',
            ])
            ->add('priorite', EnumType::class, [
                'label' => 'Priorité',
                'class' => Priorite::class,
                'choice_label' => static fn (Priorite $p): string => $p->libelle(),
                'empty_data' => Priorite::NORMALE->value,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Intervention::class]);
    }
}
