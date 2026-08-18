<?php

namespace api\components;

use api\components\correo\HelperCorreo;

class HelperMFA
{

    public static function startMFA($user)
    {
        $code = sprintf("%06d", mt_rand(0, 999999));
        $user->mfa_code = $code;
        $user->mfa_created_at = time();
        $user->save();
    }

    private static function getMethods($user)
    {
        return ['email1' => ['type' => 'email', 'email' => $user->email]];
    }

    public static function getMaskedMethods($user)
    {
        $methods = self::getMethods($user);

        foreach ($methods as $key => $value) {
            if ($value['type'] == 'email') {
                $value['email'] = self::maskEmail($value['email']);
                $methods[$key] = $value;
            } else {
                unset($methods[$key]);
            }
        }

        return $methods;
    }

    public static function sendMFA($user, $methodKey)
    {
        $code = $user->mfa_code;

        if (!$code || !self::isNonExpired($user)) {
            return false;
        }

        $method = self::getMethods($user)[$methodKey];

        if ($method['type'] == 'email') {
            $response = HelperCorreo::mfa($method['email'], $code);
            if (!$response['status']) {
                return false;
            }
        } else {
            return false;
        }

        return true;
    }

    public static function verifyMFA($user, $code)
    {
        $isValid = self::isNonExpired($user) && $user->mfa_code == $code;

        if ($isValid) {
            $user->mfa_code = null;
            $user->mfa_created_at = null;
            $user->save();
        }

        return $isValid;
    }

    private static function isNonExpired($user)
    {
        return (time() - $user->mfa_created_at) < 300;
    }

    private static function maskEmail($email)
    {
        list($user, $domain) = explode('@', $email);

        $masked = substr($user, 0, 1) . str_repeat('*', strlen($user) - 3) . substr($user, -2);

        return $masked . '@' . $domain;
    }
}
