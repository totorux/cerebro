<?php

namespace App\Form;

use App\Entity\ImprimantesModeles;
use App\Entity\OS;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Doctrine\ORM\EntityRepository;

class ImprimantesModelesType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('Ref', TextType::class, ['label' => 'Référence du modèle'])
            ->add('Nom', HiddenType::class, ['data' => '0',])
            ->add('Os', EntityType::class, [
              'class' => OS::class,
              'query_builder' => function (EntityRepository $Os) {
                return $Os->createQueryBuilder('u')
                ->orderBy('u.System', 'ASC');
              },
              'choice_label' => function(OS $OS) {
                return $OS->getSystem();
              },
              'label' => 'Système d\'exploitation pour les pilotes'
            ])
            ->add('save', SubmitType::class, [
                'label' => 'Enregistrer',
                'attr' => ['class' => 'btn btn-success']
              ])
            ->add('saveAndAdd', SubmitType::class, [
                'label' => 'Enregistrer & ajouter configuration',
                'attr' => ['class' => 'btn btn-outline-success']
              ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ImprimantesModeles::class,
        ]);
    }
}
