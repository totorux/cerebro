<?php

namespace App\Form;

use App\Entity\ServeurStatut;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;

class ServeurStatutType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('Statuts', ChoiceType::class, [
              'choices' => [
                'En production' => 1,
                'Hors ligne' => 0,
                'Mise à jour' => 3,
    ]])
            ->add('Openvpn', CheckboxType::class, [
          'label' => 'Gestion OpenVPN ?',
          'required' => false,
          ])
            ->add('Proxy', CheckboxType::class, [
          'label' => 'Gestion Proxy ?',
          'required' => false,
          ])
            ->add('WGGSM', CheckboxType::class, [
          'label' => 'Gestion WireGuard GSM ?',
          'required' => false,
          ])
            ->add('WGPC', CheckboxType::class, [
          'label' => 'Gestion WireGuard PC ?',
          'required' => false,
          ])
            ->add('MenusVisibles', ChoiceType::class, [
          'label' => 'Menus affichés',
          'choices' => array_flip(array_map(function ($menu) {
              return $menu[0];
          }, ServeurStatut::MENUS)),
          'multiple' => true,
          'expanded' => true,
          'required' => false,
          ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ServeurStatut::class,
        ]);
    }
}
