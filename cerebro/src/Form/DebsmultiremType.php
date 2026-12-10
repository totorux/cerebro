<?php

namespace App\Form;

use App\Entity\Debsmultirem;
use App\Entity\Debs;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Doctrine\ORM\EntityRepository;

class DebsmultiremType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('Debs', EntityType::class, [
              'class' => Debs::class,
              'query_builder' => function (EntityRepository $Debs) {
                return $Debs->createQueryBuilder('u')
                ->orderBy('u.System', 'ASC');
              },
              'choice_label' => function(Debs $Debs) {
                if ($Debs->getRepochk() != 1) {
                    $rep_stat = "Out of testing repository";
                } else {
                    $rep_stat = "In testing repository";
                }
                return $rep_stat . ' : ' . $Debs->getSystem()->getSystem() . ' : ' . $Debs->getName() . ' : ' . $Debs->getVersion();
              },
              'label' => 'Liste des debs :',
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
            'data_class' => Debsmultirem::class,
        ]);
    }
}
