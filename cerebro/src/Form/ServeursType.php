<?php

namespace App\Form;

use App\Entity\Serveurs;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\TextType;

class ServeursType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('NomServeur', TextType::class, ['label' => 'Nom du serveur (nom court du serveur)'])
            ->add('Adresse', TextType::class, ['label' => 'Adresse du serveur (pour la résolution de nom)'])
            ->add('OptionMontage', TextType::class, ['label' => 'Arguments de montage fstab'])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Serveurs::class,
        ]);
    }
}
