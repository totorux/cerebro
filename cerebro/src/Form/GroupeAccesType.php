<?php

namespace App\Form;

use App\Entity\GroupeAcces;
use App\Security\Outils;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Groupe interne : nom, description, groupe par défaut des nouveaux comptes AD,
 * et un droit (aucun / consultation / modification) par page du menu (champs « droit_<rubrique>__<page> »).
 */
class GroupeAccesType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', TextType::class, ['label' => 'Nom du groupe'])
            ->add('description', TextType::class, ['label' => 'Description', 'required' => false])
            ->add('defautAd', CheckboxType::class, [
                'label' => 'Groupe par défaut des nouveaux comptes AD',
                'required' => false,
                'help' => 'Un compte AD qui se connecte pour la première fois est placé dans ce groupe.',
            ]);

        foreach (Outils::cles() as $outil) {
            $builder->add('droit_' . Outils::champ($outil), ChoiceType::class, [
                'label' => Outils::libelleComplet($outil),
                'mapped' => false,
                'expanded' => true,
                'choices' => ['Aucun' => '', 'Consultation' => Outils::LECTURE, 'Modification' => Outils::MODIFICATION],
                'empty_data' => '',
                'placeholder' => false,
            ]);
        }

        // Droits du groupe -> cases cochées
        $builder->addEventListener(FormEvents::POST_SET_DATA, static function (FormEvent $event): void {
            $groupe = $event->getData();
            if (!$groupe instanceof GroupeAcces) {
                return;
            }
            foreach (Outils::cles() as $outil) {
                $event->getForm()->get('droit_' . Outils::champ($outil))->setData($groupe->getDroit($outil) ?? '');
            }
        });

        // Cases cochées -> droits du groupe
        $builder->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event): void {
            $groupe = $event->getData();
            if (!$groupe instanceof GroupeAcces) {
                return;
            }
            $droits = [];
            foreach (Outils::cles() as $outil) {
                $droits[$outil] = $event->getForm()->get('droit_' . Outils::champ($outil))->getData() ?: null;
            }
            $groupe->setDroits($droits);
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => GroupeAcces::class]);
    }
}
