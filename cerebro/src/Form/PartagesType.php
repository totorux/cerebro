<?php

namespace App\Form;

use App\Entity\Partages;
use App\Entity\Services;
use App\Entity\Serveurs;
use Symfony\Component\Form\AbstractType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Doctrine\ORM\EntityRepository;

class PartagesType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('NomPartage', TextType::class, ['label' => 'Nom du partage'])
            ->add('Arguments', HiddenType::class, ['data' => '0',])
            ->add('Serveur', EntityType::class, [
              'class' => Serveurs::class,
              'query_builder' => function (EntityRepository $Serveurs) {
                return $Serveurs->createQueryBuilder('u')
                ->orderBy('u.NomServeur', 'ASC');
              },
              'choice_label' => 'nomserveur',
              'label' => 'Serveur hébergeant le partage'
            ])
            ->add('IdService', EntityType::class, [
              'class' => Services::class,
              'query_builder' => function (EntityRepository $Services) {
                return $Services->createQueryBuilder('u')
                ->where('u.Nom LIKE :Nom OR u.Nom LIKE :Nom2')
                ->setParameter('Nom', 'S\_%')
                ->setParameter('Nom2', 'EnAttente')
                ->orderBy('u.Nom', 'ASC');
              },
              'choice_label' => 'nom',
              'attr' => ['class' => 'select2'],
              'label' => 'Service principal qui doit avoir accès au partage'
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Partages::class,
        ]);
    }
}
