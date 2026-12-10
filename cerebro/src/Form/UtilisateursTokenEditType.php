<?php

namespace App\Form;

use App\Entity\UtilisateursToken;
use App\Entity\Token;
use Symfony\Component\Form\AbstractType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Doctrine\ORM\EntityRepository;

class UtilisateursTokenEditType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
      // SELECT * FROM token LEFT JOIN utilisateurs_token_token ON token.id = utilisateurs_token_token.token_id WHERE utilisateurs_token_token.utilisateurs_token_id IS null OR utilisateurs_token_token.utilisateurs_token_id = '2' ORDER BY token.num_serie ASC
        $id_utilsateur = $options['data']->getUtilisateur()->getId();
        $builder
            ->add('Token', EntityType::class, [
              'class' => Token::class,
              'query_builder' => function (EntityRepository $Token) use($id_utilsateur) {
                return $Token->createQueryBuilder('u')
                ->LeftJoin('u.utilisateursTokens','attu')
                ->Where("u.lost = 0 AND attu.Utilisateur IS null OR attu.Utilisateur = $id_utilsateur")
                ->orderBy('u.numSerie', 'ASC');
              },
              'choice_label' => function(Token $Token) {
                return $Token->getnumSerie();
              },
              'label' => 'Liste des tokens :',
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
            'data_class' => UtilisateursToken::class,
        ]);
    }
}
