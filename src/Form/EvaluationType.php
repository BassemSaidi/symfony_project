<?php

namespace App\Form;

use App\Entity\Evaluation;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class EvaluationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('note', ChoiceType::class, [
                'label' => 'Note',
                'choices' => ['5 — Très satisfait' => 5, '4 — Satisfait' => 4, '3 — Correct' => 3, '2 — Insatisfait' => 2, '1 — Très insatisfait' => 1],
                'placeholder' => 'Choisir une note',
            ])
            ->add('commentaire', TextareaType::class, ['label' => 'Commentaire', 'required' => false])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Evaluation::class]);
    }
}
