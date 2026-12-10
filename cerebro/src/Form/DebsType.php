<?php

namespace App\Form;

use App\Entity\Debs;
use App\Entity\OS;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Doctrine\ORM\EntityRepository;

class DebsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('File', FileType::class, [
              'label' => 'Fichier deb à importer (200 Mo max.)',
              'mapped' => false,
              'required' => true
            ])
            ->add('System', EntityType::class, [
              'class' => OS::class,
              'query_builder' => function (EntityRepository $Os) {
                return $Os->createQueryBuilder('u')
                ->orderBy('u.System', 'DESC');
              },
              'choice_label' => function(OS $Os) {
                 return $Os->getSystem();
              },
              'label' => 'Système de destination :'
            ])
            ->add('save', SubmitType::class, [
                'label' => 'Enregistrer',
                'attr' => ['class' => 'btn btn-success']
              ])
            ->add('saveAndAdd', SubmitType::class, [
                'label' => 'Enregistrer & ajouter',
                'attr' => ['class' => 'btn btn-outline-success']
              ])
            ->add('saveAndConstruct', SubmitType::class, [
                'label' => 'Enregistrer et construire le dépôt',
                'attr' => ['class' => 'btn btn-outline-success']
              ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Debs::class,
        ]);
    }
}
