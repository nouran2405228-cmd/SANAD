<?php

declare(strict_types=1);

namespace Sanad\Models;

/** English / Arabic message catalogue (the frontend is bilingual). */
final class SignUpMessages
{
    private const MESSAGES = [
        'name_invalid' => [
            'en' => 'Please enter a valid full name (2-120 characters).',
            'ar' => 'يرجى إدخال اسم كامل صحيح (من 2 إلى 120 حرفًا).',
        ],
        'email_invalid' => [
            'en' => 'Please enter a valid email address.',
            'ar' => 'يرجى إدخال بريد إلكتروني صحيح.',
        ],
        'email_taken' => [
            'en' => 'An account with this email already exists.',
            'ar' => 'يوجد حساب مسجل بهذا البريد الإلكتروني بالفعل.',
        ],
        'phone_invalid' => [
            'en' => 'Please enter a valid mobile number.',
            'ar' => 'يرجى إدخال رقم جوال صحيح.',
        ],
        'phone_taken' => [
            'en' => 'An account with this mobile number already exists.',
            'ar' => 'يوجد حساب مسجل بهذا الرقم بالفعل.',
        ],
        'password_weak' => [
            'en' => 'Password must be 8-72 characters with upper and lower case letters, a number and a symbol.',
            'ar' => 'يجب أن تتكون كلمة السر من 8 إلى 72 حرفًا وتشمل حروفًا كبيرة وصغيرة ورقمًا ورمزًا.',
        ],
        'role_invalid' => [
            'en' => 'Please choose a valid account type.',
            'ar' => 'يرجى اختيار نوع حساب صحيح.',
        ],
        'gender_invalid' => [
            'en' => 'Please select your gender.',
            'ar' => 'يرجى اختيار الجنس.',
        ],
        'dob_invalid' => [
            'en' => 'Please enter a valid date of birth.',
            'ar' => 'يرجى إدخال تاريخ ميلاد صحيح.',
        ],
        'blood_invalid' => [
            'en' => 'Please select a valid blood type.',
            'ar' => 'يرجى اختيار فصيلة دم صحيحة.',
        ],
        'department_required' => [
            'en' => 'Please enter your specialty or department.',
            'ar' => 'يرجى إدخال التخصص أو القسم.',
        ],
        'department_unknown' => [
            'en' => 'We could not find that department. Please check the name.',
            'ar' => 'تعذر العثور على هذا القسم. يرجى التحقق من الاسم.',
        ],
        'license_required' => [
            'en' => 'Please enter your license or staff ID.',
            'ar' => 'يرجى إدخال رقم الترخيص أو الرقم الوظيفي.',
        ],
        'license_invalid' => [
            'en' => 'License / staff ID may contain letters, numbers, - _ / and be at most 30 characters.',
            'ar' => 'يجب أن يحتوي رقم الترخيص على حروف وأرقام فقط (حتى 30 خانة).',
        ],
        'license_taken' => [
            'en' => 'This license or staff ID is already registered.',
            'ar' => 'رقم الترخيص أو الرقم الوظيفي مسجل بالفعل.',
        ],
        'csrf_invalid' => [
            'en' => 'Your session expired. Please refresh the page and try again.',
            'ar' => 'انتهت صلاحية الجلسة. يرجى تحديث الصفحة والمحاولة مرة أخرى.',
        ],
        'method_not_allowed' => [
            'en' => 'Invalid request method.',
            'ar' => 'طريقة الطلب غير صحيحة.',
        ],
        'login_invalid' => [
            'en' => 'Invalid email or password.',
            'ar' => 'البريد الإلكتروني أو كلمة السر غير صحيحة.',
        ],
        'server_error' => [
            'en' => 'Something went wrong. Please try again later.',
            'ar' => 'حدث خطأ ما. يرجى المحاولة لاحقًا.',
        ],
        'success_patient' => [
            'en' => 'Account created successfully. Redirecting to your dashboard...',
            'ar' => 'تم إنشاء الحساب بنجاح. جارٍ تحويلك إلى لوحة التحكم...',
        ],
        'success_pending' => [
            'en' => 'Your request is pending and waiting for approval.',
            'ar' => 'طلبك قيد الانتظار وبانتظار الموافقة.',
        ],
    ];

    public static function get(string $code, string $lang = 'en'): string
    {
        $lang = $lang === 'ar' ? 'ar' : 'en';

        return self::MESSAGES[$code][$lang] ?? self::MESSAGES['server_error'][$lang];
    }
}
