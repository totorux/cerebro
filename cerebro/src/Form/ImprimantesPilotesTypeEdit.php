<?php

namespace App\Form;

use App\Entity\ImprimantesPilotes;
use App\Entity\ImprimantesModeles;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Doctrine\ORM\EntityRepository;

class ImprimantesPilotesTypeEdit extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('Modeles', EntityType::class, [
              'class' => ImprimantesModeles::class,
              'query_builder' => function (EntityRepository $ImprimantesModeles) {
                return $ImprimantesModeles->createQueryBuilder('u')
                ->orderBy('u.Ref', 'ASC');
              },
              'choice_label' => function(ImprimantesModeles $ImprimantesModeles) {
                 return $ImprimantesModeles->getRef() . ' - Système de destination : ' . ($ImprimantesModeles->getOs()?->getSystem() ?? '-') . ' - Configurations : ' . $ImprimantesModeles->getNbConfigurations();
              },
              'label' => 'Modèles d\'imprimante :'
            ])
            ->add('Nom', TextType::class, [
              'label' => 'Nom affiché sur le poste :',
              'trim' => true
            ])
            ->add('Ppd', FileType::class, [
              'label' => 'Fichier pilote (fichier PPD)',
              'mapped' => false,
              'required' => false
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ImprimantesPilotes::class,
        ]);
    }
}
