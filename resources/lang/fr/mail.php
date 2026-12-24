<?php

return [
    'hello' => 'Bonjour :name,',
    'bye' => 'Cordialement,',
    'link' => 'Si le bouton ne fonctionne pas, copiez cette adresse dans votre navigateur :',
    'confirm' => [
        'subject' => 'Confirmez votre adresse pour :app',
        'text' => 'Vous avez demandé un compte sur :app. Confirmez que cette adresse est la vôtre.',
        'button' => "Confirmer l'adresse",
        'after' => "Le lien est valable :hours heure. Si vous n'avez rien demandé, ne faites rien. Aucun compte n'est créé sans vous.|Le lien est valable :hours heures. Si vous n'avez rien demandé, ne faites rien. Aucun compte n'est créé sans vous.",
    ],
    'known' => [
        'subject' => 'Vous avez déjà un compte sur :app',
        'text' => "Quelqu'un a demandé un nouveau compte sur :app avec votre adresse. Vous en avez déjà un, rien n'a donc changé.",
        'button' => 'Se connecter',
        'after' => "Mot de passe oublié ? Vous pouvez en définir un nouveau sur la page de connexion. Si ce n'était pas vous, ne faites rien.",
    ],
    'still' => [
        'subject' => 'Votre demande sur :app',
        'text' => "Votre demande de compte sur :app est déjà enregistrée. Un administrateur va l'examiner et vous recevrez la réponse par e-mail.",
    ],
    'yes' => [
        'subject' => 'Votre compte sur :app est prêt',
        'text' => "Un administrateur a accepté. Connectez-vous avec votre nom d'utilisateur :name et le mot de passe choisi.",
        'button' => 'Se connecter',
    ],
    'no' => [
        'subject' => 'Votre demande sur :app',
        'text' => "Un administrateur a examiné votre demande de compte sur :app et ne l'a pas acceptée.",
        'why' => 'La raison : :reason',
    ],
    'tell' => [
        'subject' => "Quelqu'un attend un compte sur :app",
        'text' => 'Personnes qui attendent votre réponse : :count (:who).',
        'button' => 'Voir les demandes',
    ],
    'rights' => 'Tous droits réservés.',
];
