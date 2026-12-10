<?php

declare(strict_types=1);

namespace Sanad\Models;

/** English / Arabic texts for the forgot/reset password flow (pages, JSON and e-mail). */
final class PasswordResetMessages
{
    private const MESSAGES = [
        'request_sent' => [
            'en' => 'If this email is registered, a password reset link has been sent. Please check your inbox (and spam folder). The link is valid for 1 hour.',
            'ar' => 'إذا كان هذا البريد الإلكتروني مسجلاً، فقد تم إرسال رابط إعادة تعيين كلمة المرور. يرجى مراجعة صندوق الوارد (والرسائل غير المرغوب فيها). الرابط صالح لمدة ساعة واحدة.',
        ],
        'email_invalid' => [
            'en' => 'Please enter a valid email address.',
            'ar' => 'يرجى إدخال بريد إلكتروني صحيح.',
        ],
        'csrf_invalid' => [
            'en' => 'Your session has expired. Please refresh the page and try again.',
            'ar' => 'انتهت صلاحية الجلسة. يرجى تحديث الصفحة والمحاولة مرة أخرى.',
        ],
        'method_not_allowed' => [
            'en' => 'Method not allowed.',
            'ar' => 'الطريقة غير مسموح بها.',
        ],
        'server_error' => [
            'en' => 'Something went wrong. Please try again later.',
            'ar' => 'حدث خطأ ما. يرجى المحاولة لاحقًا.',
        ],
        'token_invalid' => [
            'en' => 'This password reset link is invalid or has expired. Please request a new one.',
            'ar' => 'رابط إعادة تعيين كلمة المرور غير صالح أو منتهي الصلاحية. يرجى طلب رابط جديد.',
        ],
        'password_short' => [
            'en' => 'Your password must be at least 8 characters long.',
            'ar' => 'يجب أن تتكون كلمة المرور من 8 أحرف على الأقل.',
        ],
        'password_long' => [
            'en' => 'Your password must be 72 characters or fewer.',
            'ar' => 'يجب ألا تزيد كلمة المرور عن 72 حرفًا.',
        ],
        'password_mismatch' => [
            'en' => 'The two passwords do not match.',
            'ar' => 'كلمتا المرور غير متطابقتين.',
        ],
        'reset_done' => [
            'en' => 'Your password has been changed. You can now log in with your new password.',
            'ar' => 'تم تغيير كلمة المرور. يمكنك الآن تسجيل الدخول بكلمة المرور الجديدة.',
        ],
        'mail_subject' => [
            'en' => 'Reset your Sanad Hospital password',
            'ar' => 'إعادة تعيين كلمة مرور مستشفى سند',
        ],
    ];

    public static function get(string $code, string $lang = 'en'): string
    {
        $lang = $lang === 'ar' ? 'ar' : 'en';

        return self::MESSAGES[$code][$lang] ?? self::MESSAGES['server_error'][$lang];
    }
}
