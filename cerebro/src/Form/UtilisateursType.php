<?php

namespace App\Form;

use App\Entity\Utilisateurs;
use App\Entity\Services;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Doctrine\ORM\EntityRepository;

class UtilisateursType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('Nom')
            ->add('Login')
            ->add('PartagePerso', CheckboxType::class, [
              'label' => 'Partage personnel',
              'required' => false,
                            'label_attr' => ['class' => 'checkbox-switch'],
              ])
            ->add('NvMdp', CheckboxType::class, [
              'label' => 'Changement de mot de passe',
              'required' => false,
                            'label_attr' => ['class' => 'checkbox-switch'],
              ])
            // Changement automatique : à venir (champ masqué, valeur conservée)
            // EN: automatic change: coming soon (field hidden, value kept)
            // Changement manuel sans mot de passe dans la base externe : saisie par l'admin (non mappée, chiffrée par le contrôleur)
            // EN: manual change without password in the external database: admin entry (unmapped, encrypted by the controller)
            ->add('MdpActuel', PasswordType::class, ['label' => 'Mot de passe actuel', 'mapped' => false, 'required' => false, 'always_empty' => true, 'attr' => ['autocomplete' => 'off']])
            ->add('MdpNouveau', PasswordType::class, ['label' => 'Nouveau mot de passe', 'mapped' => false, 'required' => false, 'always_empty' => true, 'attr' => ['autocomplete' => 'new-password']])
            ->add('MdpConfirmation', PasswordType::class, ['label' => 'Confirmation du nouveau mot de passe', 'mapped' => false, 'required' => false, 'always_empty' => true, 'attr' => ['autocomplete' => 'new-password']])
            ->add('IPOVPN', TextType::class, [
              'label' => 'IP OpenVPN',
              'required' => false,
              ])
            ->add('IPWGGSM', TextType::class, [
              'label' => 'IP WireGuard GSM',
              'required' => false,
              ])
            ->add('IPWGPC', TextType::class, [
              'label' => 'IP WireGuard PC',
              'required' => false,
              ])
            ->add('Service', EntityType::class, [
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
              'required' => false
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Utilisateurs::class,
        ]);
    }
}
