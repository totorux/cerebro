<?php

namespace App\Form;

use App\Entity\Ordinateur;
use App\Entity\Printer;
use Symfony\Component\Form\AbstractType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Doctrine\ORM\EntityRepository;

class OrdinateurToPrinterNewType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
          ->add('ordinateur', EntityType::class, [
            'class' => Ordinateur::class,
            'query_builder' => function (EntityRepository $Ordinateur) {
              return $Ordinateur->createQueryBuilder('u')
              ->LeftJoin('u.printers','ordipart')
              ->Where('ordipart.id IS null')
              ->orderBy('u.numS', 'ASC');
            },
            'choice_label' => function(Ordinateur $Ordinateur) {
              return $Ordinateur->getNumS() . ' - ' . $Ordinateur->getNom();
            },
            'label' => 'Ordinateur qui doit accéder à l\'imprimante'
          ])
        ->add('printers', EntityType::class, [
          'class' => Printer::class,
          'query_builder' => function (EntityRepository $Printer) {
            return $Printer->createQueryBuilder('u')
            ->orderBy('u.InventoryNumber', 'ASC');
          },
          'choice_label' => function(Printer $Printer) {
            return $Printer->getInventoryNumber() . ' - ' . $Printer->getName();
          },
          'multiple' => true,
          'expanded' => false,
          'label' => 'Imprimante',
          'attr'  => ['class' => 'duallistbox'],
          'by_reference' => false,
          'required' => false
        ])
    ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            // 'data_class' => Ordinateur::class,
        ]);
    }
}
