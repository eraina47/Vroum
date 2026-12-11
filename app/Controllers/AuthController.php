<?php

declare(strict_types=1);

namespace Vroum\Controllers;

use Vroum\Repositories\UserRepository;
use Vroum\Services\AuthService;
use Vroum\Services\PasswordResetService;
use Vroum\Services\ProfileService;
use Vroum\Support\Csrf;
use Vroum\Support\FlashMessage;
use Vroum\Support\HttpErrorResponder;
use Vroum\Support\Session;
use Vroum\Support\View;

final class AuthController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly UserRepository $users,
        private readonly ProfileService $profile,
        private readonly PasswordResetService $passwordReset
    ) {
    }

    public function showRegister(): void
    {
        if (isset($_SESSION['user_id'])) {
            $this->redirect('/login');
        }
        View::render('auth/register', ['title' => 'Créer un compte']);
    }

    public function register(): void
    {
        if (!$this->validateCsrf()) {
            \Flight::response()->status(400);
            FlashMessage::set('error', 'La requête a expiré. Rechargez la page et réessayez.');
            View::render('auth/register', [
                'title' => 'Créer un compte',
            ]);
            return;
        }

        $name = $this->postString('display_name');
        $email = $this->postString('email');
        $password = $this->postString('password');
        $confirmation = $this->postString('password_confirmation');
        if (
            $password !== $confirmation
            || !$this->auth->register($name, $email, $password)
        ) {
            \Flight::response()->status(422);
            View::render('auth/register', [
                'title' => 'Créer un compte',
                'displayName' => $name,
                'email' => $email,
                'error' => 'Impossible de créer le compte. Corrigez les champs signalés.',
                'fieldErrors' => $this->registrationFieldErrors($name, $email, $password, $confirmation),
            ]);
            return;
        }

        FlashMessage::set('success', 'Votre compte a été créé. Consultez votre boîte e-mail pour vérifier votre adresse avant de réserver.');
        $this->redirect('/login');
    }

    public function showLogin(): void
    {
        if (isset($_SESSION['user_id'])) {
            $user = $this->users->findById((int) $_SESSION['user_id']);
            if (
                $user === null
                || (int) $user['is_active'] !== 1
                || (int) $user['session_version'] !== (int) ($_SESSION['session_version'] ?? -1)
            ) {
                Session::logout();
                Session::start();
            } else {
                $_SESSION['current_user'] = $user;
                $this->redirect('/accueil');
            }
        }
        View::render('auth/login', ['title' => 'Connexion']);
    }

    public function showForgotPassword(): void
    {
        View::render('auth/forgot_password', ['title' => 'Mot de passe oublié']);
    }

    public function requestPasswordReset(): void
    {
        if (!$this->validateCsrf()) {
            \Flight::response()->status(400);
            View::render('auth/forgot_password', [
                'title' => 'Mot de passe oublié',
                'error' => 'La requête a expiré. Rechargez la page et réessayez.',
                'email' => $this->postString('email'),
            ]);
            return;
        }

        $fields = $_POST;
        unset($fields['_csrf']);
        if (array_diff(array_keys($fields), ['email', 'new_password', 'password_confirmation']) !== []) {
            \Flight::response()->status(422);
            View::render('auth/forgot_password', [
                'title' => 'Mot de passe oublié',
                'error' => 'Seuls l’adresse e-mail et le nouveau mot de passe sont acceptés ici.',
            ]);
            return;
        }

        $ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        if (filter_var($ipAddress, FILTER_VALIDATE_IP) === false) {
            $ipAddress = 'unknown';
        }
        $email = $this->postString('email');
        $result = $this->passwordReset->resetByEmail(
            $email,
            $this->postString('new_password'),
            $this->postString('password_confirmation'),
            $ipAddress
        );
        if ($result === 'password_reset') {
            FlashMessage::set('success', 'Votre mot de passe a été modifié. Vous pouvez vous connecter.');
            $this->redirect('/login');
        }

        $messages = [
            'invalid_email' => 'Saisissez une adresse e-mail valide.',
            'password_mismatch' => 'Les deux mots de passe ne correspondent pas.',
            'invalid_password' => 'Le mot de passe doit contenir entre 12 et 128 caractères.',
            'unknown_account' => 'Aucun compte actif ne correspond à cette adresse e-mail.',
            'too_many_attempts' => 'Trop de tentatives. Réessayez dans quelques minutes.',
        ];
        \Flight::response()->status($result === 'too_many_attempts' ? 429 : 422);
        View::render('auth/forgot_password', [
            'title' => 'Mot de passe oublié',
            'error' => $messages[$result] ?? 'La modification du mot de passe a échoué.',
            'email' => $email,
            'fieldErrors' => match ($result) {
                'invalid_email', 'unknown_account' => ['email' => $messages[$result]],
                'password_mismatch' => ['password_confirmation' => $messages[$result]],
                'invalid_password' => ['new_password' => $messages[$result]],
                default => [],
            },
        ]);
    }

    public function login(): void
    {
        if (!$this->validateCsrf()) {
            \Flight::response()->status(400);
            FlashMessage::set('error', 'La requête a expiré. Rechargez la page et réessayez.');
            View::render('auth/login', [
                'title' => 'Connexion',
            ]);
            return;
        }

        $email = $this->postString('email');
        $password = $this->postString('password');
        $ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        if (filter_var($ipAddress, FILTER_VALIDATE_IP) === false) {
            $ipAddress = 'unknown';
        }

        if (!$this->auth->login($email, $password, $ipAddress)) {
            \Flight::response()->status(401);
            View::render('auth/login', [
                'title' => 'Connexion',
                'email' => $email,
                'error' => 'Identifiants incorrects.',
                'fieldErrors' => [
                    'email' => 'Vérifiez l’adresse e-mail et le mot de passe.',
                    'password' => 'Vérifiez l’adresse e-mail et le mot de passe.',
                ],
            ]);
            return;
        }

        $user = $this->users->findByEmail(AuthService::normalizeEmail($email));
        if ($user === null) {
            Session::logout();
            throw new \RuntimeException('Le compte connecté est introuvable.');
        }

        $currentUser = $this->users->findById((int) $user['id']);
        if ($currentUser === null) {
            Session::logout();
            throw new \RuntimeException('Le compte connecté est introuvable.');
        }
        $_SESSION['current_user'] = $currentUser;
        FlashMessage::set('success', 'Connexion réussie.');
        $this->redirect('/accueil');
    }

    public function logout(): void
    {
        if (!$this->validateCsrf()) {
            \Flight::response()->status(400);
            FlashMessage::set('error', 'La requête a expiré. Rechargez la page et réessayez.');
            View::render('auth/login', [
                'title' => 'Connexion',
            ]);
            return;
        }

        Session::logout();
        Session::start();
        FlashMessage::set('success', 'Vous êtes déconnecté.');
        $this->redirect('/login');
    }

    public function account(): void
    {
        View::render('auth/account', [
            'title' => 'Mon compte',
            'user' => $_SESSION['current_user'],
        ]);
    }

    public function updateProfile(): void
    {
        if (!$this->validateCsrf()) {
            \Flight::response()->status(400);
            $this->renderAccount('La requête a expiré. Rechargez la page et réessayez.');
            return;
        }

        $fields = $_POST;
        unset($fields['_csrf']);
        $result = $this->profile->updatePersonalInformation(
            (int) $_SESSION['current_user']['id'],
            $fields
        );
        if ($result !== 'updated') {
            \Flight::response()->status($result === 'account_missing' ? 404 : 422);
            $this->renderAccount($result === 'account_missing'
                ? 'Compte introuvable.'
                : 'Le nom et la langue ne sont pas valides. Les champs non autorisés ont été refusés.', $fields);
            return;
        }

        FlashMessage::set('success', 'Votre profil a été mis à jour.');
        $this->redirect('/profil');
    }

    public function requestEmailChange(): void
    {
        if (!$this->validateCsrf()) {
            \Flight::response()->status(400);
            $this->renderAccount('La requête a expiré. Rechargez la page et réessayez.');
            return;
        }

        $fields = $_POST;
        unset($fields['_csrf']);
        if (
            array_diff(array_keys($fields), ['email', 'current_password']) !== []
            || !isset($fields['email'], $fields['current_password'])
            || !is_string($fields['email'])
            || !is_string($fields['current_password'])
        ) {
            \Flight::response()->status(422);
            $this->renderAccount('Seule une nouvelle adresse et le mot de passe actuel sont acceptés ici.');
            return;
        }

        $result = $this->profile->requestEmailChange(
            (int) $_SESSION['current_user']['id'],
            $fields['email'],
            $fields['current_password']
        );
        if ($result !== 'email_sent') {
            \Flight::response()->status($result === 'account_missing' ? 404 : 422);
            $messages = [
                'account_missing' => 'Compte introuvable.',
                'invalid_email' => 'Saisissez une adresse e-mail valide.',
                'same_email' => 'Cette adresse est déjà celle de votre compte.',
                'email_unavailable' => 'Cette adresse est déjà utilisée ou en attente de confirmation.',
                'current_password_invalid' => 'Le mot de passe actuel est incorrect.',
                'mail_unavailable' => 'Le lien n’a pas pu être envoyé. Vérifiez la configuration du service e-mail.',
            ];
            $this->renderAccount(
                $messages[$result] ?? 'La demande de changement d’adresse a échoué.',
                ['email' => $fields['email']],
                match ($result) {
                    'invalid_email', 'same_email', 'email_unavailable' => ['email' => $messages[$result]],
                    'current_password_invalid' => ['current_password' => $messages[$result]],
                    default => [],
                }
            );
            return;
        }

        FlashMessage::set(
            'success',
            'Un lien de confirmation a été envoyé à la nouvelle adresse. Il expire dans 30 minutes.'
        );
        $this->redirect('/profil');
    }

    public function showEmailConfirmation(): void
    {
        header('Referrer-Policy: no-referrer');
        $token = $_GET['token'] ?? '';
        $validToken = is_string($token) && preg_match('/\A[a-f0-9]{64}\z/D', $token) === 1;
        View::render('auth/confirm_email', [
            'title' => 'Confirmer l’adresse e-mail',
            'token' => $validToken ? $token : '',
            'validToken' => $validToken,
        ]);
    }

    public function showEmailVerification(string $token): void
    {
        header('Referrer-Policy: no-referrer');
        $state = $this->auth->emailTokenState($token);
        View::render('auth/verify_email', ['title' => 'Vérifier l’adresse e-mail', 'token' => $token, 'state' => $state]);
    }

    public function verifyEmail(string $token): void
    {
        header('Referrer-Policy: no-referrer');
        if (!$this->validateCsrf()) {
            \Flight::response()->status(400);
            View::render('auth/verify_email', ['title' => 'Vérifier l’adresse e-mail', 'token' => $token, 'state' => 'error']);
            return;
        }
        $state = $this->auth->verifyEmail($token);
        \Flight::response()->status($state === 'verified' ? 200 : ($state === 'expired_token' ? 410 : 400));
        View::render('auth/verify_email', ['title' => 'Vérifier l’adresse e-mail', 'token' => $token, 'state' => $state]);
    }

    public function resendEmailVerification(): void
    {
        if ($this->validateCsrf()) {
            $email = $this->postString('email');
            $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            if (filter_var($ip, FILTER_VALIDATE_IP) === false) $ip = 'unknown';
            $this->auth->resendVerification($email, $ip);
        }
        FlashMessage::set('success', 'Si cette adresse correspond à un compte non vérifié, un lien sera envoyé.');
        $this->redirect(isset($_SESSION['user_id']) ? '/profil' : '/login?verification=1');
    }

    public function confirmEmailChange(): void
    {
        header('Referrer-Policy: no-referrer');
        if (!$this->validateCsrf()) {
            \Flight::response()->status(400);
            $this->renderEmailConfirmation('invalid_token', 'La requête a expiré. Rechargez la page et réessayez.');
            return;
        }

        $fields = $_POST;
        unset($fields['_csrf']);
        if (
            array_diff(array_keys($fields), ['token']) !== []
            || !isset($fields['token'])
            || !is_string($fields['token'])
        ) {
            \Flight::response()->status(422);
            $this->renderEmailConfirmation('invalid_token', 'Seul le jeton de confirmation est accepté.');
            return;
        }

        $result = $this->profile->confirmEmailChange($fields['token']);
        $messages = [
            'email_confirmed' => 'Votre nouvelle adresse e-mail est maintenant confirmée.',
            'expired_token' => 'Ce lien a expiré. Depuis votre profil, demandez un nouveau lien.',
            'email_unavailable' => 'Cette adresse e-mail ne peut plus être utilisée. Contactez un administrateur.',
            'invalid_token' => 'Ce lien est invalide ou a déjà été utilisé.',
        ];
        \Flight::response()->status(match ($result) {
            'email_confirmed' => 200,
            'expired_token' => 410,
            'email_unavailable' => 409,
            default => 400,
        });
        $this->renderEmailConfirmation($result, $messages[$result] ?? 'La confirmation a échoué.');
    }

    public function showPasswordChange(): void
    {
        View::render('auth/change_password', [
            'title' => 'Changer le mot de passe',
            'user' => $_SESSION['current_user'],
            'forced' => (int) $_SESSION['current_user']['must_change_password'] === 1,
        ]);
    }

    public function changePassword(): void
    {
        if (!$this->validateCsrf()) {
            \Flight::response()->status(400);
            $this->renderPasswordChange('La requête a expiré. Rechargez la page et réessayez.');
            return;
        }

        if (array_diff(array_keys($_POST), ['_csrf', 'current_password', 'new_password', 'password_confirmation']) !== []) {
            \Flight::response()->status(422);
            $this->renderPasswordChange('Les champs non autorisés ont été refusés.');
            return;
        }

        $user = $_SESSION['current_user'];
        $fields = $_POST;
        unset($fields['_csrf']);
        if (array_diff(
            array_keys($fields),
            ['current_password', 'new_password', 'password_confirmation']
        ) !== []) {
            // Jamais de champ supplémentaire (ex. « role ») : la requête entière est refusée.
            \Flight::response()->status(422);
            $this->renderPasswordChange('Seuls le mot de passe actuel et le nouveau mot de passe sont acceptés ici.');
            return;
        }

        $newPassword = $this->postString('new_password');
        if ($newPassword !== $this->postString('password_confirmation')) {
            \Flight::response()->status(422);
            $this->renderPasswordChange('Les deux nouveaux mots de passe ne correspondent pas.', [
                'password_confirmation' => 'Les deux nouveaux mots de passe ne correspondent pas.',
            ]);
            return;
        }
        if (!AuthService::isValidPassword($newPassword)) {
            \Flight::response()->status(422);
            $this->renderPasswordChange('Le nouveau mot de passe doit contenir entre 12 et 128 caractÃ¨res.', [
                'new_password' => 'Le nouveau mot de passe doit contenir entre 12 et 128 caractÃ¨res.',
            ]);
            return;
        }
        if (!$this->auth->changePassword(
                (int) $user['id'],
                $this->postString('current_password'),
                $newPassword
            )) {
            \Flight::response()->status(422);
            $message = 'Mot de passe actuel incorrect ou nouveau mot de passe invalide.';
            $this->renderPasswordChange($message, [
                'current_password' => $message,
            ]);
            return;
        }

        FlashMessage::set('success', 'Votre mot de passe a été modifié.');
        $this->redirect('/profil');
    }

    public function adminUsers(): void
    {
        View::render('admin/users', [
            'title' => 'Gestion des comptes',
            'users' => $this->users->listForAdministration(),
            'roles' => ['visiteur', 'utilisateur', 'gestionnaire', 'administrateur'],
            'user' => $_SESSION['current_user'],
        ]);
    }

    public function changeRole(string $id): void
    {
        if (!$this->validateCsrf()) {
            \Flight::response()->status(400);
            $this->renderAdminUsers('La requête a expiré. Rechargez la page et réessayez.');
            return;
        }

        $userId = filter_var($id, FILTER_VALIDATE_INT);
        $role = $this->postString('role');
        $currentUserId = (int) $_SESSION['current_user']['id'];
        $fields = $_POST;
        unset($fields['_csrf']);
        if ($userId === false || array_diff(array_keys($fields), ['role']) !== []) {
            \Flight::response()->status(422);
            $this->renderAdminUsers('Le rôle demandé ne peut pas être appliqué.');
            return;
        }
        if ((int) $userId === $currentUserId && $role !== 'administrateur') {
            \Flight::response()->status(422);
            $this->renderAdminUsers('Vous ne pouvez pas retirer votre propre rôle d’administrateur.');
            return;
        }
        if (!$this->auth->changeRole((int) $userId, $role, $currentUserId)) {
            $target = $this->users->findById((int) $userId);
            \Flight::response()->status($target === null ? 404 : 422);
            $this->renderAdminUsers(match (true) {
                $target === null => 'Compte introuvable.',
                $target['role'] === 'administrateur' && $role !== 'administrateur'
                    => 'Impossible de retirer le dernier administrateur actif.',
                default => 'Le rôle demandé ne peut pas être appliqué.',
            });
            return;
        }

        FlashMessage::set('success', 'Le rôle du compte a été modifié.');
        $this->redirect('/admin/utilisateurs');
    }

    public function resetPassword(string $id): void
    {
        if (!$this->validateCsrf()) {
            \Flight::response()->status(400);
            $this->renderAdminUsers('La requête a expiré. Rechargez la page et réessayez.');
            return;
        }

        $userId = filter_var($id, FILTER_VALIDATE_INT);
        if ($userId === false || (int) $userId === (int) $_SESSION['current_user']['id']) {
            \Flight::response()->status(422);
            $this->renderAdminUsers('Impossible de réinitialiser ce compte.');
            return;
        }

        $temporaryPassword = $this->auth->resetPasswordByAdministrator(
            (int) $userId,
            (int) $_SESSION['current_user']['id']
        );
        if ($temporaryPassword === null) {
            \Flight::response()->status(404);
            $this->renderAdminUsers('Compte introuvable.');
            return;
        }

        $_SESSION['reset_password_flash'][(int) $userId] = $temporaryPassword;
        FlashMessage::set('success', 'Le mot de passe temporaire est prêt. Il ne sera affiché qu’une fois.');
        $this->redirect('/admin/utilisateurs/' . (int) $userId . '/reset-result');
    }

    public function showResetResult(string $id): void
    {
        $userId = filter_var($id, FILTER_VALIDATE_INT);
        $temporaryPassword = $userId === false
            ? null
            : ($_SESSION['reset_password_flash'][(int) $userId] ?? null);
        if (!is_string($temporaryPassword)) {
            $this->redirect('/admin/utilisateurs');
        }

        unset($_SESSION['reset_password_flash'][(int) $userId]);
        View::render('admin/reset_result', [
            'title' => 'Mot de passe temporaire',
            'temporaryPassword' => $temporaryPassword,
        ]);
    }

    private function renderPasswordChange(string $error, array $fieldErrors = []): void
    {
        FlashMessage::set('error', $error);
        View::render('auth/change_password', [
            'title' => 'Changer le mot de passe',
            'user' => $_SESSION['current_user'],
            'forced' => (int) $_SESSION['current_user']['must_change_password'] === 1,
            'fieldErrors' => $fieldErrors,
        ]);
    }

    private function renderAccount(string $error, array $formValues = [], array $fieldErrors = []): void
    {
        $userId = (int) ($_SESSION['current_user']['id'] ?? 0);
        $user = $this->users->findById($userId);
        if ($user === null) {
            \Flight::response()->status(404);
            View::render('errors/404', ['title' => 'Compte introuvable']);
            return;
        }

        FlashMessage::set('error', $error);
        if ($fieldErrors === [] && (isset($formValues['display_name']) || isset($formValues['locale']))) {
            $fieldErrors = [
                'display_name' => 'VÃ©rifiez le nom saisi.',
                'locale' => 'Choisissez une langue valide.',
            ];
        }
        View::render('auth/account', [
            'title' => 'Mon compte',
            'user' => $user,
            'formValues' => $formValues,
            'fieldErrors' => $fieldErrors,
        ]);
    }

    private function renderEmailConfirmation(string $result, string $message): void
    {
        FlashMessage::set($result === 'email_confirmed' ? 'success' : 'error', $message);
        View::render('auth/confirm_email', [
            'title' => 'Confirmer l’adresse e-mail',
            'confirmed' => $result === 'email_confirmed',
            'validToken' => false,
            'token' => '',
        ]);
    }

    private function renderAdminUsers(string $error): void
    {
        FlashMessage::set('error', $error);
        View::render('admin/users', [
            'title' => 'Gestion des comptes',
            'users' => $this->users->listForAdministration(),
            'roles' => ['visiteur', 'utilisateur', 'gestionnaire', 'administrateur'],
            'user' => $_SESSION['current_user'],
            'error' => $error,
        ]);
    }

    private function validateCsrf(): bool
    {
        return Csrf::isValid($_POST['_csrf'] ?? null);
    }

    private function registrationFieldErrors(string $name, string $email, string $password, string $confirmation): array
    {
        $errors = [];
        $name = trim($name);
        if ($name === '' || strlen($name) > 100) {
            $errors['display_name'] = 'Saisissez un nom de 1 a 100 caracteres.';
        }
        if (filter_var(AuthService::normalizeEmail($email), FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Saisissez une adresse e-mail valide.';
        } elseif (
            $name !== ''
            && strlen($name) <= 100
            && AuthService::isValidPassword($password)
            && $password === $confirmation
        ) {
            $errors['email'] = 'Cette adresse ne peut pas etre utilisee pour creer un compte.';
        }
        if (!AuthService::isValidPassword($password)) {
            $errors['password'] = 'Le mot de passe doit contenir entre 12 et 128 caracteres.';
        }
        if ($password !== $confirmation) {
            $errors['password_confirmation'] = 'Les mots de passe ne correspondent pas.';
        }

        return $errors;
    }

    private function postString(string $key): string
    {
        $value = $_POST[$key] ?? '';
        return is_string($value) ? $value : '';
    }

    private function redirect(string $path): never
    {
        header('Location: ' . $path, true, 303);
        exit;
    }
}
