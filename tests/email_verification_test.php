<?php

declare(strict_types=1);

use Vroum\Repositories\UserRepository;
use Vroum\Services\AuthService;
use Vroum\Services\LoginRateLimiter;
use Vroum\Services\MailTransport;

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec(file_get_contents(dirname(__DIR__) . '/database/schema.sql'));
$users = new UserRepository($pdo);
$mailer = new class implements MailTransport {
    public array $messages = [];
    public function send(string $recipient, string $subject, string $body): bool { $this->messages[] = compact('recipient','subject','body'); return true; }
};
$limiter = new LoginRateLimiter($pdo);
$service = new AuthService($users, $limiter);
$service->configureEmailVerification($mailer, 'http://127.0.0.1:8000');
$email='verify@example.test';
if (!$service->register('Verification Test',$email,'correct-horse-battery')) throw new RuntimeException('Inscription refusée.');
$row=$users->findByEmail($email);
if ($row === null || $row['email_verified_at'] !== null || preg_match('#/verifier-email/([a-f0-9]{64})#',$mailer->messages[0]['body'] ?? '',$m)!==1) throw new RuntimeException('Le compte ou le lien de vérification est incorrect.');
$token=$m[1];
$stored=$pdo->query('SELECT email_verify_token_hash,email_verify_expires_at FROM "user" WHERE email='.$pdo->quote($email))->fetch();
if ($stored['email_verify_token_hash']!==hash('sha256',$token) || $stored['email_verify_token_hash']===$token || abs(strtotime($stored['email_verify_expires_at'].' UTC')-(time()+86400))>2 || $service->emailTokenState($token)!=='valid') throw new RuntimeException('Le jeton doit être haché et valide 24 h.');
if ($service->verifyEmail($token)!=='verified' || $service->verifyEmail($token)!=='invalid_token') throw new RuntimeException('Le jeton valide ou déjà utilisé est mal traité.');
$pdo->exec('INSERT INTO "user" (display_name,email,password_hash,email_verify_token_hash,email_verify_expires_at) VALUES (\'Expired\',\'expired@example.test\',\'x\',\''.hash('sha256',str_repeat('a',64)).'\',\'2000-01-01 00:00:00\')');
if ($service->emailTokenState(str_repeat('a',64))!=='expired_token' || $pdo->query('SELECT email_verify_token_hash FROM "user" WHERE email=\'expired@example.test\'')->fetchColumn()!==null) throw new RuntimeException('Le jeton expiré doit être refusé et effacé.');
$before=count($mailer->messages);
for ($i=0;$i<8;$i++) $service->resendVerification($email,'192.0.2.80');
if (count($mailer->messages)>$before+5) throw new RuntimeException('Le renvoi ne respecte pas la limite de demandes.');

require dirname(__DIR__) . '/database/cli_bootstrap.php';
require __DIR__ . '/support/route_harness.php';
$databaseFile=sys_get_temp_dir().DIRECTORY_SEPARATOR.'vroum_email_verify_'.bin2hex(random_bytes(4)).'.sqlite';
$webPdo=new PDO('sqlite:'.$databaseFile); $webPdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION); migrate_database($webPdo);
$webUsers=new UserRepository($webPdo); $webUsers->create('Unverified','unverified@example.test',password_hash('mot-de-passe-test-12',PASSWORD_DEFAULT));
$webPdo->exec('UPDATE "user" SET email_verified_at=NULL WHERE email=\'unverified@example.test\'');
[$server,$baseUrl]=start_test_server(dirname(__DIR__),$databaseFile);
try {
    $browser=new Browser($baseUrl); $browser->login('unverified@example.test','mot-de-passe-test-12');
    $formPage=$browser->request('GET','/commandes/nouveau');
    if (!str_contains($formPage['body'],'Vérifiez votre adresse') || !str_contains($formPage['body'],'action="/renvoyer-verification"')) throw new RuntimeException('Le bandeau et le bouton de renvoi ne sont pas visibles.');
    $csrf=$browser->csrf('/commandes/nouveau');
    $response=$browser->request('POST','/commandes',['_csrf'=>$csrf]);
    if ($response['status']!==303 || $response['location']!=='/profil' || (int)$webPdo->query('SELECT COUNT(*) FROM "order"')->fetchColumn()!==0) throw new RuntimeException('Une réservation non vérifiée a été créée.');
} finally { proc_terminate($server); }
@unlink($databaseFile);
echo "Vérification e-mail : jeton valide, expiration, usage unique, limite de renvoi et refus de réservation vérifiés.\n";
