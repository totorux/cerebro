<?php

namespace App\Form;

use App\Entity\Compte;
use App\Entity\GroupeAcces;
use App\Security\PolitiqueMotDePasse;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Compte Cerebro (local ou AD).
 * Options : creation (identifiant et source modifiables), super_admin_modifiable
 * (case « super administrateur » proposée seulement à un super administrateur).
 */
class CompteType extends AbstractType
{
    public function __construct(private readonly PolitiqueMotDePasse $politique)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('identifiant', TextType::class, [
                'label' => 'Identifiant de connexion',
                'disabled' => !$options['creation'],
                'help' => $options['creation'] ? "Compte AD : l'identifiant de l'annuaire (ex. sAMAccountName). Enregistré en minuscules." : null,
            ])
            ->add('source', ChoiceType::class, [
                'label' => 'Type de compte',
                'disabled' => !$options['creation'],
                'choices' => ['Local (mot de passe dans Cerebro)' => Compte::SOURCE_LOCAL, 'AD (mot de passe de l\'annuaire)' => Compte::SOURCE_AD],
                'expanded' => true,
                'help' => $options['creation'] ? 'Un compte AD peut être créé à l\'avance pour lui attribuer ses groupes avant sa première connexion.' : null,
            ])
            ->add('nom', TextType::class, [
                'label' => 'Nom complet',
                'required' => false,
                'help' => 'Compte AD : repris de l\'annuaire à chaque connexion.',
            ])
            ->add('actif', CheckboxType::class, [
                'label' => 'Compte actif (peut se connecter)',
                'required' => false,
            ])
            ->add('groupes', EntityType::class, [
                'class' => GroupeAcces::class,
                'label' => 'Groupes',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'query_builder' => static fn (EntityRepository $r) => $r->createQueryBuilder('g')->orderBy('g.nom', 'ASC'),
                'choice_label' => static fn (GroupeAcces $g) => $g->getNom() . ($g->getDescription() ? ' — ' . $g->getDescription() : ''),
            ])
            ->add('nouveauMotDePasse', RepeatedType::class, [
                'type' => PasswordType::class,
                'mapped' => false,
                'required' => false,
                'invalid_message' => 'Les deux mots de passe ne correspondent pas.',
                'first_options' => [
                    'label' => $options['creation'] ? 'Mot de passe' : 'Nouveau mot de passe',
                    'help' => $options['creation'] ? PolitiqueMotDePasse::AIDE_COMPTE_CREATION : PolitiqueMotDePasse::AIDE_COMPTE_MODIFICATION,
                    'help_translation_parameters' => $this->politique->parametres(),
                    'attr' => ['autocomplete' => 'new-password'],
                ],
                'second_options' => ['label' => 'Confirmation', 'attr' => ['autocomplete' => 'new-password']],
                'constraints' => $this->politique->contraintes(),
            ]);

        if ($options['super_admin_modifiable']) {
            $builder->add('superAdmin', CheckboxType::class, [
                'label' => 'Super administrateur (tous les droits, y compris la gestion des comptes)',
                'required' => false,
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Compte::class,
            'creation' => false,
            'super_admin_modifiable' => false,
        ]);
        $resolver->setAllowedTypes('creation', 'bool');
        $resolver->setAllowedTypes('super_admin_modifiable', 'bool');
    }
}
