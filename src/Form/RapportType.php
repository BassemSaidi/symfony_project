<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

final class RapportType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('rapport', TextareaType::class, [
            'label' => 'Rapport d\'intervention',
            'attr' => ['rows' => 5],
            'constraints' => [new Assert\NotBlank()],
        ]);
    }
}
