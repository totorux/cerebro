<?php

namespace App\Form;

use App\Entity\UtilisateursTse;
use App\Entity\ServeursTSE;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Doctrine\ORM\EntityRepository;

class UtilisateursTseTypeEdit extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('Tse', EntityType::class, [
              'class' => ServeursTSE::class,
              'query_builder' => function (EntityRepository $ServeursTSE) {
                return $ServeursTSE->createQueryBuilder('u')
                ->orderBy('u.NomServeur', 'ASC');
              },
              'choice_label' => function(ServeursTSE $ServeursTSE) {
                return $ServeursTSE->getNomServeur();
              },
              'label' => 'Serveurs TSE à rendre accessibles',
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
            'data_class' => UtilisateursTse::class,
        ]);
    }
}
