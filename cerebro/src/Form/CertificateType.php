<?php

namespace App\Form;

use App\Entity\Certificate;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\OptionsResolver\OptionsResolver;

class CertificateType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('Nom')
            ->add('Fichier', FileType::class, [
              'label' => 'Certificat',
              'mapped' => false,
              'required' => false
            ])
            ->add('Datecreation', DateType::class, [
              'widget' => 'single_text',
                            'label' => 'Date de création',
])
            ->add('Dateexpiration', DateType::class, [
              'widget' => 'single_text',
                            'label' => 'Date d\'expiration',
])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Certificate::class,
        ]);
    }
}
