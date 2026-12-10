<?php

namespace App\Form;

use App\Entity\OS;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraints\Regex;
use App\Service\DistributionPreparation;

class OSType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            // Nom lu par tous les scripts (dossiers, dépôts, nom de code) : Système_NomDeCode_Version
            // EN: name read by every script (folders, repositories, codename): System_Codename_Version
            ->add('System', TextType::class, [
                'label' => 'Renseigner le nom d\'un nouveau système d\'exploitation :',
                'help' => 'Format : Système_NomDeCode_Version, ex. Ubuntu_Noble_24.04 ou Debian_Trixie_13 (le nom de code est celui des dépôts).',
                'constraints' => [new Regex(pattern: DistributionPreparation::MOTIF_NOM, message: 'Format attendu : Système_NomDeCode_Version, ex. Ubuntu_Noble_24.04.')],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => OS::class,
        ]);
    }
}
