<?php

namespace App\Form;

use App\Entity\Vpn;
use App\Entity\Utilisateurs;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

class VpnType extends AbstractType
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

        // On n'ajoute le champ utilisateur QUE si c'est une création (pas encore d'id)
        $builder->addEventListener(
            FormEvents::PRE_SET_DATA,
            function (FormEvent $event) {
                $vpn = $event->getData();
                $form = $event->getForm();

                if (!$vpn || !$vpn->getId()) {
                    $form->add('IdUtilisateurs', EntityType::class, [
                        'class' => Utilisateurs::class,
                        'query_builder' => function (EntityRepository $Utilisateurs) {
                            return $Utilisateurs->createQueryBuilder('u')
                                ->leftJoin('u.vpn', 'vpn')
                                ->where('vpn.AccesVPN IS null and vpn.AccesProxy IS null')
                                ->orderBy('u.Login', 'ASC');
                        },
                        'choice_label' => function (Utilisateurs $Utilisateurs) {
                            return $Utilisateurs->getLogin() . ' - ' . $Utilisateurs->getNom();
                        },
                        'label' => 'Nom de l\'utilisateur',
                    ]);
                }
            }
        );
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Vpn::class,
        ]);
    }
}