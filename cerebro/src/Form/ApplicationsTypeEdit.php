<?php

namespace App\Form;

use App\Entity\Applications;
use App\Entity\Services;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Doctrine\ORM\EntityRepository;

class ApplicationsTypeEdit extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('Nom')
            ->add('Descriptions')
            ->add('Scripts', FileType::class, [
              'label' => 'Script d\'installation (fichier sh)',
              'mapped' => false,
              'required' => false
            ])
            ->add('IdServices', EntityType::class, [
              'class' => Services::class,
              'query_builder' => function (EntityRepository $Service) {
                return $Service->createQueryBuilder('u')
                ->where('u.Nom LIKE :Nom OR u.Nom LIKE :Nom2')
                ->setParameter('Nom', 'S\_%')
                ->setParameter('Nom2', 'EnAttente')
                ->orderBy('u.Nom', 'ASC');
              },
              'label' => 'Services : ',
              'choice_label' => 'Nom',
              'multiple' => true,
              'expanded' => false,
              'attr'  => ['class' => 'duallistbox'],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Applications::class,
        ]);
    }
}
