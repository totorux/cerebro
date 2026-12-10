<?php

namespace App\Form;

use App\Entity\UtilisateursApplications;
use App\Entity\Utilisateurs;
use App\Entity\Applications;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Doctrine\ORM\EntityRepository;

class UtilisateursApplicationsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('Utilisateur', EntityType::class, [
              'class' => Utilisateurs::class,
              'query_builder' => function (EntityRepository $Utilisateurs) {
                return $Utilisateurs->createQueryBuilder('u')
                ->LeftJoin('u.utilisateursApplications','utilpart')
                ->Where('utilpart.Utilisateur IS null')
                ->orderBy('u.Login', 'ASC');
              },
              'choice_label' => function(Utilisateurs $Utilisateurs) {
                return $Utilisateurs->getLogin() . ' - ' . $Utilisateurs->getNom();
              },
              'label' => 'Utilisateur qui doit accéder aux applications'
            ])
            ->add('Applications', EntityType::class, [
              'class' => Applications::class,
              'query_builder' => function (EntityRepository $Applications) {
                return $Applications->createQueryBuilder('u')
                ->orderBy('u.Nom', 'ASC');
              },
              'choice_label' => function(Applications $Applications) {
                return $Applications->getNom();
              },
              'label' => 'Applications à rendre accessibles',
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
            'data_class' => UtilisateursApplications::class,
        ]);
    }
}
