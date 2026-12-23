<?php

namespace App\Form;

use App\Entity\Categorie;
use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/** Choix d'un intervenant actif ; ceux de la spécialité demandée sont proposés en premier. */
final class AffectationType extends AbstractType
{
    public function __construct(private readonly UserRepository $users)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('intervenant', EntityType::class, [
            'label' => 'Intervenant',
            'class' => User::class,
            'choices' => $this->users->findIntervenants(actifsSeulement: true),
            'choice_label' => static fn (User $u): string => $u.($u->getSpecialite() ? ' — '.$u->getSpecialite()->getLibelle() : ''),
            'preferred_choices' => static fn (User $u): bool => null !== $u->getSpecialite() && $u->getSpecialite() === $options['categorie'],
            'placeholder' => 'Choisir un intervenant',
            'constraints' => [new Assert\NotNull()],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('categorie');
        $resolver->setAllowedTypes('categorie', Categorie::class);
    }
}
