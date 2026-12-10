<?php

namespace App\Form;

use App\Entity\DesktopConf;
use App\Entity\Services;
use App\Entity\OS;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Doctrine\ORM\EntityRepository;

class DesktopConfTypeEdit extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('Name', TextType::class, ['label' => 'Nom de la règle'])
            ->add('Script', FileType::class, [
              'label' => 'Script de configuration (fichier sh)',
              'mapped' => false,
              'required' => false
            ])
            ->add('Os', EntityType::class, [
              'class' => OS::class,
              'query_builder' => function (EntityRepository $Os) {
                return $Os->createQueryBuilder('u')
                ->orderBy('u.System', 'ASC');
              },
              'choice_label' => function(OS $Os) {
                 return $Os->getSystem();
              },
              'label' => 'Système de destination :'
            ])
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
            'data_class' => DesktopConf::class,
        ]);
    }
}
