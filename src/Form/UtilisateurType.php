<?php

namespace App\Form;

use App\Entity\Categorie;
use App\Entity\Departement;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/** Les champs « role » et « motDePasse » sont traités par UtilisateurController. */
final class UtilisateurType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $nouveau = $options['nouveau'];

        $builder
            ->add('prenom', TextType::class, ['label' => 'Prénom', 'empty_data' => ''])
            ->add('nom', TextType::class, ['label' => 'Nom', 'empty_data' => ''])
            ->add('email', EmailType::class, ['label' => 'Adresse e-mail', 'empty_data' => ''])
            ->add('telephone', TelType::class, ['label' => 'Téléphone', 'required' => false])
            ->add('departement', EntityType::class, [
                'label' => 'Département',
                'class' => Departement::class,
                'choice_label' => 'nom',
                'placeholder' => 'Choisir un département',
            ])
            ->add('role', ChoiceType::class, [
                'label' => 'Rôle',
                'mapped' => false,
                'choices' => array_flip(User::ROLES),
                'data' => $options['role'],
                'placeholder' => 'Choisir un rôle',
                'constraints' => [new Assert\NotBlank()],
            ])
            ->add('specialite', EntityType::class, [
                'label' => 'Spécialité',
                'class' => Categorie::class,
                'choice_label' => 'libelle',
                'required' => false,
                'placeholder' => 'Aucune',
                'help' => 'Pour un intervenant uniquement ; ignorée pour les autres rôles.',
            ])
            ->add('motDePasse', PasswordType::class, [
                'label' => $nouveau ? 'Mot de passe' : 'Nouveau mot de passe',
                'mapped' => false,
                'required' => $nouveau,
                'help' => $nouveau ? '8 caractères au minimum.' : 'Laisser vide pour garder le mot de passe actuel.',
                'attr' => ['autocomplete' => 'new-password'],
                'constraints' => [
                    ...($nouveau ? [new Assert\NotBlank()] : []),
                    new Assert\Length(min: 8, max: 4096),
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => User::class, 'nouveau' => false, 'role' => null]);
        $resolver->setAllowedTypes('nouveau', 'bool');
        $resolver->setAllowedTypes('role', ['null', 'string']);
    }
}
