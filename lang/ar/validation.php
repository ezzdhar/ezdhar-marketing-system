<?php

return [
    'required' => 'حقل :attribute مطلوب.',
    'string' => 'حقل :attribute لازم يكون نص.',
    'email' => 'اكتب بريد إلكتروني صحيح.',
    'unique' => ':attribute ده مستخدم قبل كده.',
    'confirmed' => 'تأكيد :attribute مش مطابق.',
    'current_password' => 'كلمة المرور الحالية غير صحيحة.',
    'different' => ':attribute لازم تكون مختلفة عن :other.',
    'in' => 'القيمة المختارة في :attribute غير صحيحة.',
    'integer' => 'حقل :attribute لازم يكون رقم صحيح.',
    'date' => 'حقل :attribute لازم يكون تاريخ صحيح.',
    'url' => 'حقل :attribute لازم يكون رابط صحيح يبدأ بـ https://',
    'boolean' => 'قيمة :attribute غير صحيحة.',
    'array' => 'قيمة :attribute غير صحيحة.',
    'exists' => 'القيمة المختارة في :attribute غير موجودة.',
    'min' => [
        'string' => ':attribute لازم تكون :min حروف على الأقل.',
        'numeric' => ':attribute لازم يكون :min على الأقل.',
        'array' => 'اختار :min على الأقل في :attribute.',
    ],
    'max' => [
        'string' => ':attribute لازم ما يزيدش عن :max حرف.',
        'numeric' => ':attribute لازم ما يزيدش عن :max.',
    ],
    'between' => [
        'numeric' => ':attribute لازم يكون بين :min و :max.',
    ],

    'attributes' => [
        'name' => 'الاسم',
        'email' => 'البريد الإلكتروني',
        'password' => 'كلمة المرور',
        'password_confirmation' => 'تأكيد كلمة المرور',
        'current_password' => 'كلمة المرور الحالية',
        'newPassword' => 'كلمة المرور',
        'role' => 'الدور',
    ],
];
