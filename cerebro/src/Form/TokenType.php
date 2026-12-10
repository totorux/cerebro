<?php

namespace App\Form;

use App\Entity\Token;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;

class TokenType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('model', TextType::class, ['label' => 'Fabricant et modèle du token'])
            ->add('numSerie', TextType::class, ['label' => 'Numéro interne et numéro de série du token'])
            ->add('u2f', TextType::class, ['label' => 'Clé pour l\'authentification U2F'])
            ->add('luks', TextType::class, ['label' => 'Clé pour l\'authentification au démarrage (LUKS)'])
            ->add('ceatedAt', DateType::class, [
              'widget' => 'single_text',
                            'label' => 'Date de création',
])
            ->add('expireAt', DateType::class, [
              'widget' => 'single_text',
                            'label' => 'Date d\'expiration',
])
            ->add('lost', CheckboxType::class, [
              'label' => 'Perdu ?',
              'required' => false,
              ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Token::class,
        ]);
    }
}
