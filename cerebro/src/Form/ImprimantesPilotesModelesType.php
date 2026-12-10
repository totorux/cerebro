<?php

namespace App\Form;

use App\Entity\ImprimantesPilotes;
use App\Entity\ImprimantesModeles;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Doctrine\ORM\EntityRepository;

class ImprimantesPilotesModelesType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('Modeles', EntityType::class, [
              'class' => ImprimantesModeles::class,
              'query_builder' => function (EntityRepository $ImprimantesModeles) use ($options) {
                return $ImprimantesModeles->createQueryBuilder('u')
                ->where('u.id = :modele')
                ->setParameter('modele', $options['modele'] )
                ->orderBy('u.Ref', 'ASC');
              },
              'choice_label' => function(ImprimantesModeles $ImprimantesModeles) {
                 return $ImprimantesModeles->getRef() . ' - Système de destination : ' . ($ImprimantesModeles->getOs()?->getSystem() ?? '-') . ' - Configurations : ' . $ImprimantesModeles->getNbConfigurations();
              },
              'label' => 'Modèles d\'imprimante :'
            ])
            ->add('Nom', TextType::class, ['label' => 'Nom affiché sur le poste :'])
            ->add('Ppd', FileType::class, [
              'label' => 'Fichier pilote (fichier PPD)',
              'mapped' => false,
              'required' => false
            ])
            ->add('save', SubmitType::class, [
                'label' => 'Enregistrer',
                'attr' => ['class' => 'btn btn-success']
              ])
            ->add('saveAndAdd', SubmitType::class, [
                'label' => 'Enregistrer & ajouter un autre pilote',
                'attr' => ['class' => 'btn btn-outline-success']
              ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ImprimantesPilotes::class,
            'modele' => false,
        ]);
    }
}
