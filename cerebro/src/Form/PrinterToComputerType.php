<?php

namespace App\Form;

use App\Entity\Printer;
use App\Entity\Ordinateur;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Doctrine\ORM\EntityRepository;

class PrinterToComputerType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
           ->add('Computer', EntityType::class, [
              'class' => Ordinateur::class,
              'query_builder' => function (EntityRepository $Ordinateur) {
                return $Ordinateur->createQueryBuilder('u')
                ->leftJoin('u.Office', 'o')->addSelect('o')
                ->orderBy('u.numS', 'ASC');
              },
              'choice_label' => function(Ordinateur $Ordinateur) {
                // Lieu du poste affiché pour choisir plus facilement / Computer location shown to help choosing
                $lieu = $Ordinateur->getOffice()?->getName();

                return $Ordinateur->getnumS() . ' - ' . $Ordinateur->getNom() . ($lieu ? ' · ' . $lieu : '');
              },
              'label' => false,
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
            'data_class' => Printer::class,
        ]);
    }
}
