<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use App\Core\Database;
use App\Core\Logger;
use App\Helpers\RateLimiter;
use App\Helpers\View;
use App\Models\BusinessRepository;
use App\Models\UserRepository;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\EmailService;
use Throwable;

final class AuthController extends BaseController
{
    private function makeAuthService(): AuthService
    {
        $pdo = Database::connection();
        $logger = new Logger(dirname(__DIR__, 3) . '/storage/logs');

        return new AuthService(
            $pdo,
            new UserRepository($pdo),
            new BusinessRepository($pdo),
            new EmailService($logger),
            new RateLimiter($pdo),
            new AuditService($pdo)
        );
    }

    public function showRegister(): string
    {
        return View::render('auth/register', [
            'title' => 'Register — PayTrack',
            'flashes' => $this->pullFlashes(),
        ], 'layouts/guest');
    }

    public function register(): string
    {
        try {
            $result = $this->makeAuthService()->register(
                (string) ($_POST['name'] ?? ''),
                (string) ($_POST['email'] ?? ''),
                (string) ($_POST['password'] ?? ''),
                (string) ($_POST['business_name'] ?? '')
            );

            session_regenerate_id(true);
            $_SESSION['user_id'] = $result['user_id'];
            $_SESSION['user_name'] = trim((string) ($_POST['name'] ?? ''));
            $_SESSION['user_role'] = 'user';
            $_SESSION['email_verified_at'] = null;
            $_SESSION['business_id'] = $result['business_id'];
            $_SESSION['_authenticated_at'] = time();

            $this->flash('success', 'Account created. Please check your email to verify your address.');
            return $this->redirect('/verify-email');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
            return $this->redirect('/register');
        }
    }

    public function showLogin(): string
    {
        return View::render('auth/login', [
            'title' => 'Sign In — PayTrack',
            'flashes' => $this->pullFlashes(),
        ], 'layouts/guest');
    }

    public function login(): string
    {
        try {
            $result = $this->makeAuthService()->login(
                (string) ($_POST['email'] ?? ''),
                (string) ($_POST['password'] ?? ''),
                (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0')
            );

            if (empty($result['user']['email_verified_at'])) {
                $this->flash('warning', 'Please verify your email address to unlock all features.');
                return $this->redirect('/verify-email');
            }

            if (($result['user']['role'] ?? 'user') === 'admin' && empty($result['business'])) {
                return $this->redirect('/admin');
            }

            return $this->redirect('/dashboard');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
            return $this->redirect('/login');
        }
    }

    public function logout(): string
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }

        return $this->redirect('/login');
    }

    public function showVerifyNotice(): string
    {
        return View::render('auth/verify', [
            'title' => 'Verify Email — PayTrack',
            'flashes' => $this->pullFlashes(),
            'isVerified' => !empty($_SESSION['email_verified_at']),
        ], 'layouts/app');
    }

    public function verifyConfirm(): string
    {
        $token = (string) ($_GET['token'] ?? '');
        $ok = $this->makeAuthService()->verifyEmail($token);

        if ($ok) {
            if (!empty($_SESSION['user_id'])) {
                $_SESSION['email_verified_at'] = gmdate('Y-m-d H:i:s');
            }
            $this->flash('success', 'Your email address has been verified.');
            return $this->redirect(!empty($_SESSION['user_id']) ? '/dashboard' : '/login');
        }

        $this->flash('danger', 'This verification link is invalid or has expired.');
        return $this->redirect(!empty($_SESSION['user_id']) ? '/verify-email' : '/login');
    }

    public function resendVerification(): string
    {
        $email = (string) ($_POST['email'] ?? '');
        try {
            $this->makeAuthService()->resendVerification($email);
        } catch (Throwable $e) {
            $this->flash('warning', $e->getMessage());
            return $this->redirect('/verify-email');
        }

        // Identical response whether or not email exists
        $this->flash('info', 'If an unverified account exists for that email, a new verification link has been sent.');
        return $this->redirect('/verify-email');
    }

    public function showForgotPassword(): string
    {
        return View::render('auth/forgot_password', [
            'title' => 'Forgot Password — PayTrack',
            'flashes' => $this->pullFlashes(),
        ], 'layouts/guest');
    }

    public function sendResetLink(): string
    {
        $email = (string) ($_POST['email'] ?? '');
        $this->makeAuthService()->requestPasswordReset($email);

        // Identical response whether or not email exists
        $this->flash('info', 'If an account matches that email address, a password reset link has been sent.');
        return $this->redirect('/forgot-password');
    }

    public function showResetPassword(): string
    {
        $token = (string) ($_GET['token'] ?? '');
        return View::render('auth/reset_password', [
            'title' => 'Reset Password — PayTrack',
            'token' => $token,
            'flashes' => $this->pullFlashes(),
        ], 'layouts/guest');
    }

    public function resetPassword(): string
    {
        $token = (string) ($_POST['token'] ?? '');
        $password = (string) ($_POST['password'] ?? '');

        try {
            $this->makeAuthService()->resetPassword($token, $password);
            $this->flash('success', 'Your password has been reset. Please sign in.');
            return $this->redirect('/login');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
            return $this->redirect('/reset-password?token=' . urlencode($token));
        }
    }
}
