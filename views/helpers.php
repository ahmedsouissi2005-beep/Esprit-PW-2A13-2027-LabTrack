<?php
/**
 * views/helpers.php
 * Petites fonctions d'affichage utilisées par les includes et les partials
 * (atelier Intégration Template : navActive, isActive, isOpen...).
 */

/** Échappe une valeur pour l'afficher sans risque de XSS */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Frontoffice (Novena) : classe "active" sur le lien du menu de la page courante */
function navActive(string $page, string $currentPage): string
{
    return $page === $currentPage ? 'active' : '';
}

/** Backoffice (Registrar) : classe "is-active" sur le lien de la sidebar */
function isActive(string $page, string $currentPage): string
{
    return $page === $currentPage ? 'is-active' : '';
}

/** Backoffice : attribut aria-current pour l'accessibilité du lien actif */
function ariaCurrent(string $page, string $currentPage): string
{
    return $page === $currentPage ? 'aria-current="page"' : '';
}

/**
 * Rond de profil : la photo du compte si elle existe, sinon ses initiales.
 * L'image passe par index.php?page=avatar (contrôle d'accès), jamais par un lien direct.
 */
function avatarHtml(UserModel $user, string $extraClass = ''): string
{
    $class = trim('lt-avatar ' . $extraClass);
    $avatar = $user->getAvatar();
    if ($avatar !== null) {
        $src = avatarUrl($user->getId(), $avatar);
        return '<img src="' . e($src) . '" alt="' . e($user->getNom()) . '" class="' . e($class) . ' lt-avatar-img">';
    }
    return '<div class="' . e($class) . '">' . e(initials($user->getNom())) . '</div>';
}

/** Fichier du site suivi de ?v=date de modification : le navigateur recharge la nouvelle version après une mise à jour */
function asset(string $path): string
{
    $file = dirname(__DIR__) . '/' . $path;
    return $path . (is_file($file) ? '?v=' . filemtime($file) : '');
}

/** Adresse de la photo d'un compte (le paramètre v change à chaque nouvelle photo : pas d'ancienne image en cache) */
function avatarUrl(int $userId, string $avatar): string
{
    return 'index.php?page=avatar&id=' . $userId . '&v=' . substr($avatar, 0, 8);
}

/**
 * Pastille du backoffice (template Registrar) : la photo si elle existe, sinon les initiales.
 * $classes : classes de taille ou de couleur, ex. "av-2 avatar-lg".
 */
function adminAvatar(int $userId, string $nom, ?string $avatar, string $classes = ''): string
{
    $class = trim('avatar ' . $classes);
    if ($avatar !== null && $avatar !== '') {
        return '<img src="' . e(avatarUrl($userId, $avatar)) . '" alt="" class="' . e($class) . ' avatar-img">';
    }
    return '<span class="' . e($class) . '" aria-hidden="true">' . e(initials($nom)) . '</span>';
}

/** Initiales d'un nom (avatar du backoffice) */
function initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $letters = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        $letters .= mb_strtoupper(mb_substr($part, 0, 1));
    }
    return $letters !== '' ? $letters : '?';
}

/**
 * Attributs à placer sur un <form> pour activer la validation JavaScript
 * (assets/js/form-validation.js) avec les messages dans la langue courante.
 */
function validationAttrs(array $t): string
{
    $messages = [
        'required' => 'err_field_required',
        'email'    => 'err_email',
        'nom'      => 'err_nom',
        'length'   => 'err_password_length',
        'match'    => 'err_password_match',
        'photo-type' => 'err_photo_type',
        'photo-size' => 'err_photo_size',
        'tag'        => 'fam_err_tag_format',  // Espace famille : code privé #0427
        'famille'    => 'fam_err_name',
        'past-date'  => 'fam_err_birth',
        'label'      => 'rap_err_label',       // Rappels & visites : médicament, titre, lieu, médecin
        'time'       => 'rap_err_time',
        'date'       => 'rap_err_date',
        'after'      => 'rap_err_end',
        'count'      => 'rap_err_count',
        'range'      => 'etsi_err_js_range',   // Et si… : nombre entre data-min et data-max (règle "number")
    ];
    $html = 'novalidate data-validate';
    foreach ($messages as $name => $key) {
        $html .= ' data-msg-' . $name . '="' . e($t[$key] ?? '') . '"';
    }
    return $html;
}

/**
 * Espace famille : rond d'un membre. La photo du compte s'il en a une, sinon ses
 * initiales sur la couleur du membre (la même que dans le calendrier et les statistiques).
 */
function memberAvatar(MembreModel $member, string $color, string $extraClass = ''): string
{
    $class = trim('lt-fam-avatar ' . $extraClass);
    if ($member->getUserId() !== null && $member->getAvatar() !== null) {
        return '<img src="' . e(avatarUrl($member->getUserId(), $member->getAvatar())) . '" alt="" class="' . e($class) . '" style="border-color:' . e($color) . '">';
    }
    return '<span class="' . e($class) . '" style="background:' . e($color) . '" aria-hidden="true">' . e(initials($member->getNom())) . '</span>';
}

/**
 * Adresse email protégée des robots collecteurs (anti-spam) : l'adresse n'est jamais écrite d'un
 * seul tenant dans le HTML. labtrack.js la recolle à l'affichage (lien mailto: cliquable) ;
 * sans JavaScript, le visiteur lit « contact [at] labtrack.tn ».
 * $before : HTML placé avant le texte (icône), déjà sûr.
 */
function obfuscatedEmail(string $email, string $before = ''): string
{
    [$user, $domain] = array_pad(explode('@', $email, 2), 2, '');
    return '<a class="lt-mail" href="#" data-u="' . e(strrev($user)) . '" data-d="' . e(strrev($domain)) . '">'
        . $before . '<span class="lt-mail-text">' . e($user) . ' [at] ' . e($domain) . '</span></a>';
}
