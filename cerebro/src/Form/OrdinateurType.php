<?php

namespace App\Form;

use App\Entity\Ordinateur;
use App\Entity\OfficePlace;
use App\Entity\Utilisateurs;
use Symfony\Component\Form\AbstractType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Doctrine\ORM\EntityRepository;

class OrdinateurType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
        ->add('numS', TextType::class, ['label' => 'Numéro d\'inventaire du poste'])
        ->add('Nom', TextType::class, ['label' => 'Nom du poste'])
        ->add('Office', EntityType::class, [
          'class' => OfficePlace::class,
          'query_builder' => function (EntityRepository $Office) {
            return $Office->createQueryBuilder('u')
            ->where('u.Name LIKE :Nom OR u.Name LIKE :Nom2')
            ->setParameter('Nom', '%')
            ->setParameter('Nom2', 'EnAttente')
            ->orderBy('u.Name', 'ASC');
          },
          'choice_label' => 'Name',
          // 'multiple' => true,
          'expanded' => false,
          'label' => 'Bureaux / Lieux :',
          // 'attr'  => ['class' => 'duallistbox'],
        ])
        ->add('Utilisateurs', EntityType::class, [
          'class' => Utilisateurs::class,
          'query_builder' => function (EntityRepository $Utilisateurs) {
            return $Utilisateurs->createQueryBuilder('u')
            ->orderBy('u.Nom', 'ASC');
          },
          'choice_label' => function(Utilisateurs $Utilisateurs) {
            return $Utilisateurs->getLogin() . ' - ' . $Utilisateurs->getNom();
          },
          'multiple' => true,
          'expanded' => false,
          'label' => 'Utilisateurs :',
          'attr'  => ['class' => 'duallistbox'],
        ])
        ->add('Loked', CheckboxType::class, [
          'label' => 'Verrouillage du poste',
          'required' => false,
          ])
    ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Ordinateur::class,
        ]);
    }
}
