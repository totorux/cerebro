<?php

namespace App\Form;

use App\Entity\UtilisateursDesktop;
use App\Entity\DesktopConf;
use Symfony\Component\Form\AbstractType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Doctrine\ORM\EntityRepository;

class UtilisateursDesktopTypeEdit extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('DesktopConf', EntityType::class, [
              'class' => DesktopConf::class,
              'query_builder' => function (EntityRepository $DesktopConf) {
                return $DesktopConf->createQueryBuilder('u')
                ->orderBy('u.Name', 'ASC');
              },
              'choice_label' => function(DesktopConf $DesktopConf) {
                return $DesktopConf->getOs()->getSystem(). ' - ' .$DesktopConf->getName();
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
            'data_class' => UtilisateursDesktop::class,
        ]);
    }
}
