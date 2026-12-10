<?php

namespace App\Form;

use App\Security\PolitiqueMotDePasse;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints as Assert;

/** Changement de son propre mot de passe (comptes locaux). */
class MotDePasseType extends AbstractType
{
    public function __construct(private readonly PolitiqueMotDePasse $politique)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('actuel', PasswordType::class, [
                'label' => 'Mot de passe actuel',
                'attr' => ['autocomplete' => 'current-password'],
                'constraints' => [new Assert\NotBlank(), new UserPassword(message: 'Mot de passe actuel incorrect.')],
            ])
            ->add('nouveau', RepeatedType::class, [
                'type' => PasswordType::class,
                'invalid_message' => 'Les deux mots de passe ne correspondent pas.',
                'first_options' => [
                    'label' => 'Nouveau mot de passe',
                    'help' => PolitiqueMotDePasse::AIDE,
                    'help_translation_parameters' => $this->politique->parametres(),
                    'attr' => ['autocomplete' => 'new-password'],
                ],
                'second_options' => ['label' => 'Confirmation', 'attr' => ['autocomplete' => 'new-password']],
                'constraints' => [new Assert\NotBlank(), ...$this->politique->contraintes()],
            ]);
    }
}
