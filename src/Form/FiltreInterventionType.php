<?php

namespace App\Form;

use App\Dto\FiltreIntervention;
use App\Entity\Categorie;
use App\Entity\User;
use App\Enum\Priorite;
use App\Enum\Statut;
use App\Repository\UserRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class FiltreInterventionType extends AbstractType
{
    public function __construct(private readonly UserRepository $users)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('statut', EnumType::class, [
                'class' => Statut::class,
                'choice_label' => static fn (Statut $s): string => $s->libelle(),
                'placeholder' => 'Tous',
            ])
            ->add('priorite', EnumType::class, [
                'label' => 'Priorité',
                'class' => Priorite::class,
                'choice_label' => static fn (Priorite $p): string => $p->libelle(),
                'placeholder' => 'Toutes',
            ])
            ->add('categorie', EntityType::class, [
                'label' => 'Catégorie',
                'class' => Categorie::class,
                'choice_label' => 'libelle',
                'placeholder' => 'Toutes',
            ])
            ->add('intervenant', EntityType::class, [
                'class' => User::class,
                'choices' => $this->users->findIntervenants(),
                'placeholder' => 'Tous',
            ])
            ->add('du', DateType::class, ['label' => 'Demandée du', 'input' => 'datetime_immutable'])
            ->add('au', DateType::class, ['label' => 'Jusqu\'au', 'input' => 'datetime_immutable'])
        ;

        foreach ($builder->all() as $champ) {
            $champ->setRequired(false);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => FiltreIntervention::class,
            'method' => 'GET',
            'csrf_protection' => false,
            // Le numéro de page est aussi dans l'adresse.
            'allow_extra_fields' => true,
        ]);
    }

    /** Pas de préfixe, pour des adresses courtes : ?statut=EN_COURS. */
    public function getBlockPrefix(): string
    {
        return '';
    }
}
