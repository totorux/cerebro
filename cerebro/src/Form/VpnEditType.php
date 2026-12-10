<?php

namespace App\Form;

use App\Entity\Vpn;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;

class VpnEditType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('AccesVPN', CheckboxType::class, [
              'label' => 'Accès VPN',
              'required' => false,
              ])
            ->add('AccesProxy', CheckboxType::class, [
              'label' => 'Accès proxy',
              'required' => false,
              ])
            ->add('WGPC', CheckboxType::class, [
              'label' => 'WireGuard PC',
              'required' => false,
              ])
            ->add('WGGSM', CheckboxType::class, [
              'label' => 'WireGuard GSM',
              'required' => false,
              ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Vpn::class,
        ]);
    }
}
