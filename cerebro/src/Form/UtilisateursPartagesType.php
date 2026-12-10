<?php

namespace App\Form;

use App\Entity\UtilisateursPartages;
use App\Entity\Utilisateurs;
use App\Entity\Partages;
use Symfony\Component\Form\AbstractType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Doctrine\ORM\EntityRepository;

class UtilisateursPartagesType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('Utilisateur', EntityType::class, [
              'class' => Utilisateurs::class,
              'query_builder' => function (EntityRepository $Utilisateurs) {
                return $Utilisateurs->createQueryBuilder('u')
                ->LeftJoin('u.utilisateursPartages','utilpart')
                ->Where('utilpart.Utilisateur IS null')
                ->orderBy('u.Login', 'ASC');
              },
              'choice_label' => function(Utilisateurs $Utilisateurs) {
                return $Utilisateurs->getLogin() . ' - ' . $Utilisateurs->getNom();
              },
              'label' => 'Utilisateur qui doit accéder au partage'
            ])
            ->add('Partages', EntityType::class, [
              'class' => Partages::class,
              'query_builder' => function (EntityRepository $Partages) {
                return $Partages->createQueryBuilder('u')
                ->orderBy('u.NomPartage', 'ASC');
              },
              'choice_label' => function(Partages $Partages) {
                return $Partages->getNomPartage() . ' sur ' . $Partages->getServeur()->getNomServeur();
              },
              'label' => 'Partages à rendre accessibles',
              'multiple' => true,
              'expanded' => false,
              'attr'  => ['class' => 'duallistbox'],
              'required' => false
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => UtilisateursPartages::class,
        ]);
    }
}
