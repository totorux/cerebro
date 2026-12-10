<?php

namespace App\Form;

use App\Entity\UtilisateursPartages;
use App\Entity\Partages;
use Symfony\Component\Form\AbstractType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Doctrine\ORM\EntityRepository;

class UtilisateursPartagesTypeEdit extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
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
