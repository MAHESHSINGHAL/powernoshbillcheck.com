<?php
/**
 * PowerNoshBillCheck.com - Authentication & Session Management
 */

if (!defined('POWERNOSH')) die('Direct access not permitted.');

class Auth {

    public static function startSession(): void {
        if (session_status() === PHP_SESSION_NONE) {
            session_name(SESSION_NAME);
            session_set_cookie_params([
                'lifetime' => SESSION_LIFETIME,
                'path'     => '/',
                'domain'   => '',
                'secure'   => isset($_SERVER['HTTPS']),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }
    }

    public static function login(array $user): void {
        self::startSession();
        session_regenerate_id(true);
        $_SESSION['user_id']   = $user['id'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['user_name'] = $user['name'];
        $_SESSION['user_email']= $user['email'];
        $_SESSION['logged_in'] = true;
        $_SESSION['login_time']= time();
    }

    public static function logout(): void {
        self::startSession();
        $_SESSION = [];
        session_destroy();
        setcookie(SESSION_NAME, '', time() - 3600, '/');
    }

    public static function isLoggedIn(): bool {
        self::startSession();
        return !empty($_SESSION['logged_in']) && !empty($_SESSION['user_id']);
    }

    public static function id(): ?int {
        return self::isLoggedIn() ? (int)$_SESSION['user_id'] : null;
    }

    public static function role(): ?string {
        return self::isLoggedIn() ? $_SESSION['user_role'] : null;
    }

    public static function user(): ?array {
        if (!self::isLoggedIn()) return null;
        return DB::fetch("SELECT * FROM users WHERE id = ?", [self::id()]);
    }

    public static function requireLogin(string $redirect = '/login.php'): void {
        if (!self::isLoggedIn()) {
            header('Location: ' . APP_URL . $redirect . '?next=' . urlencode($_SERVER['REQUEST_URI'] ?? '/'));
            exit;
        }
    }

    public static function requireRole(string $role): void {
        self::requireLogin();
        if (self::role() !== $role && self::role() !== 'admin') {
            http_response_code(403);
            include dirname(__DIR__) . '/403.php';
            exit;
        }
    }

    public static function requireAdmin(): void {
        self::requireLogin();
        if (self::role() !== 'admin') {
            http_response_code(403);
            include dirname(__DIR__) . '/403.php';
            exit;
        }
    }

    /** Register a new user. Returns user ID or throws on failure. */
    public static function register(string $name, string $email, string $password, string $role = 'retailer'): int {
        $existing = DB::fetch("SELECT id FROM users WHERE email = ?", [strtolower(trim($email))]);
        if ($existing) {
            throw new RuntimeException('An account with this email already exists.');
        }
        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
        $userId = DB::insert('users', [
            'name'     => trim($name),
            'email'    => strtolower(trim($email)),
            'password' => $hash,
            'role'     => $role,
        ]);
        // Create profile
        if ($role === 'retailer') {
            DB::insert('retailer_profiles', ['user_id' => $userId]);
            DB::insert('subscriptions', [
                'user_id'    => $userId,
                'plan'       => 'free',
                'billing_cycle' => 'monthly',
                'amount'     => 0,
                'start_date' => date('Y-m-d'),
                'status'     => 'active',
            ]);
        }
        return $userId;
    }

    /** Attempt login. Returns user array or false. */
    public static function attempt(string $email, string $password): array|false {
        $user = DB::fetch("SELECT * FROM users WHERE email = ? AND is_active = 1", [strtolower(trim($email))]);
        if (!$user || !password_verify($password, $user['password'])) return false;
        if (!$user['email_verified']) throw new RuntimeException('Please verify your email first.');
        return $user;
    }

    /** Create & store email verification token */
    public static function createVerificationToken(int $userId): string {
        DB::query("DELETE FROM email_verification_tokens WHERE user_id = ?", [$userId]);
        $token = bin2hex(random_bytes(32));
        DB::insert('email_verification_tokens', [
            'user_id'    => $userId,
            'token'      => $token,
            'expires_at' => date('Y-m-d H:i:s', time() + 86400),
        ]);
        return $token;
    }

    /** Verify email with token. Returns user ID or false. */
    public static function verifyEmail(string $token): int|false {
        $row = DB::fetch(
            "SELECT * FROM email_verification_tokens WHERE token = ? AND expires_at > NOW()",
            [$token]
        );
        if (!$row) return false;
        DB::update('users', ['email_verified' => 1], ['id' => $row['user_id']]);
        DB::query("DELETE FROM email_verification_tokens WHERE id = ?", [$row['id']]);
        return (int)$row['user_id'];
    }

    /** Create password reset token */
    public static function createPasswordResetToken(int $userId): string {
        DB::query("DELETE FROM password_reset_tokens WHERE user_id = ?", [$userId]);
        $token = bin2hex(random_bytes(32));
        DB::insert('password_reset_tokens', [
            'user_id'    => $userId,
            'token'      => $token,
            'expires_at' => date('Y-m-d H:i:s', time() + 3600),
        ]);
        return $token;
    }

    /** Reset password with token. Returns true or false. */
    public static function resetPassword(string $token, string $newPassword): bool {
        $row = DB::fetch(
            "SELECT * FROM password_reset_tokens WHERE token = ? AND expires_at > NOW()",
            [$token]
        );
        if (!$row) return false;
        $hash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);
        DB::update('users', ['password' => $hash], ['id' => $row['user_id']]);
        DB::query("DELETE FROM password_reset_tokens WHERE id = ?", [$row['id']]);
        return true;
    }

    /** Return current user's active subscription */
    public static function subscription(): ?array {
        if (!self::isLoggedIn()) return null;
        return DB::fetch(
            "SELECT * FROM subscriptions WHERE user_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1",
            [self::id()]
        );
    }

    public static function plan(): string {
        return self::subscription()['plan'] ?? 'free';
    }

    public static function planLimit(string $key): mixed {
        return PLAN_LIMITS[self::plan()][$key] ?? null;
    }
}
