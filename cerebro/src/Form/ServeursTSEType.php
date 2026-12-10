<?php

namespace App\Form;

use App\Entity\ServeursTSE;
use App\Entity\Services;
use Symfony\Component\Form\AbstractType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Doctrine\ORM\EntityRepository;

class ServeursTSEType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('NomServeur', TextType::class, ['label' => 'Nom du serveur'])
            ->add('IPServeur', TextType::class, ['label' => 'Adresse du serveur (pour la résolution de nom)'])
            ->add('Groupe', EntityType::class, [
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
            'data_class' => ServeursTSE::class,
        ]);
    }
}
