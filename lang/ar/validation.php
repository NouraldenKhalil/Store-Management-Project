<?php

return [

    /*
    |--------------------------------------------------------------------------
    | رسائل التحقق
    |--------------------------------------------------------------------------
    */

    'accepted'             => 'يجب قبول :attribute.',
    'active_url'           => 'الرابط :attribute غير صالح.',
    'after'                => 'يجب أن يكون :attribute تاريخًا بعد :date.',
    'alpha'                => 'يجب أن لا يحتوي :attribute سوى على حروف.',
    'alpha_dash'           => 'يجب أن لا يحتوي :attribute سوى على حروف، أرقام ومطّات.',
    'alpha_num'            => 'يجب أن يحتوي :attribute على حروفٍ وأرقامٍ فقط.',
    'array'                => 'يجب أن يكون :attribute مصفوفة.',
    'before'               => 'يجب أن يكون :attribute تاريخًا قبل :date.',
    'between'              => [
        'numeric' => 'يجب أن تكون قيمة :attribute بين :min و :max.',
        'file'    => 'يجب أن يكون حجم الملف :attribute بين :min و :max كيلوبايت.',
        'string'  => 'يجب أن يكون عدد حروف النّص :attribute بين :min و :max.',
        'array'   => 'يجب أن يحتوي :attribute على عدد من العناصر بين :min و :max.',
    ],
    'boolean'              => 'يجب أن تكون قيمة :attribute إما true أو false.',
    'confirmed'            => 'تأكيد :attribute غير متطابق.',
    'date'                 => ':attribute ليس تاريخًا صالحًا.',
    'date_format'          => 'لا يتوافق :attribute مع الشكل :format.',
    'different'            => 'يجب أن يكون الحقلان :attribute و :other مختلفين.',
    'digits'               => 'يجب أن يحتوي :attribute على :digits رقمًا.',
    'digits_between'       => 'يجب أن يحتوي :attribute بين :min و :max رقمًا.',
    'email'                => 'يجب أن يكون :attribute بريدًا إلكترونيًا صحيح البنية.',
    'exists'               => ':attribute غير موجود.',
    'file'                 => 'يجب أن يكون :attribute ملفًا.',
    'filled'               => 'الحقل :attribute إجباري.',
    'image'                => 'يجب أن يكون :attribute صورة.',
    'in'                   => ':attribute غير صالح.',
    'integer'              => 'يجب أن يكون :attribute عددًا صحيحًا.',
    'ip'                   => 'يجب أن يكون :attribute عنوان IP صحيحًا.',
    'json'                 => 'يجب أن يكون :attribute نص JSON صالحًا.',
    'max'                  => [
        'numeric' => 'يجب أن تكون قيمة :attribute مساوية أو أصغر من :max.',
        'file'    => 'يجب أن لا يتجاوز حجم الملف :attribute :max كيلوبايت.',
        'string'  => 'يجب أن لا يتجاوز عدد حروف النّص :attribute :max.',
        'array'   => 'يجب أن لا يحتوي :attribute على أكثر من :max عناصر/عنصر.',
    ],
    'min'                  => [
        'numeric' => 'يجب أن تكون قيمة :attribute أكبر من أو تساوي :min.',
        'file'    => 'يجب أن يكون حجم الملف :attribute أكبر من أو يساوي :min كيلوبايت.',
        'string'  => 'يجب أن يكون عدد حروف النّص :attribute أكبر من أو يساوي :min.',
        'array'   => 'يجب أن يحتوي :attribute على الأقل على :min عُنصرًا/عناصر.',
    ],
    'not_in'               => ':attribute المُختار غير صالح.',
    'numeric'              => 'يجب على :attribute أن يكون رقمًا.',
    'present'              => 'يجب تقديم :attribute.',
    'regex'                => 'صيغة :attribute غير صحيحة.',
    'required'             => 'حقل :attribute مطلوب.',
    'required_if'          => 'حقل :attribute مطلوب في حال ما إذا كان :other يساوي :value.',
    'required_unless'      => 'حقل :attribute مطلوب إلا إذا كان :other ضمن :values.',
    'required_with'        => 'حقل :attribute مطلوب إذا توفّر :values.',
    'required_without'     => 'حقل :attribute مطلوب إذا لم يتوفّر :values.',
    'same'                 => 'يجب أن يتطابق :attribute مع :other.',
    'size'                 => [
        'numeric' => 'يجب أن تكون قيمة :attribute مساوية لـ :size.',
        'file'    => 'يجب أن يكون حجم الملف :attribute :size كيلوبايت.',
        'string'  => 'يجب أن يحتوي النص :attribute على :size حرفًا.',
        'array'   => 'يجب أن يحتوي :attribute على :size عنصرًا/عناصر.',
    ],
    'string'               => 'يجب أن يكون :attribute نصًا.',
    'timezone'             => 'يجب أن يكون :attribute نطاقًا زمنيًا صحيحًا.',
    'unique'               => ':attribute مستخدم من قبل.',
    'url'                  => 'صيغة الرابط :attribute غير صحيحة.',

    /*
    |--------------------------------------------------------------------------
    | تخصيص أسماء الحقول
    |--------------------------------------------------------------------------
    */

    'attributes' => [
        'name' => 'الاسم',
        'store_name' => 'اسم المحل',
        'phone_number' => 'رقم الهاتف',
        'address' => 'العنوان',
        'type' => 'النوع',
        'description' => 'الوصف',
        'price' => 'السعر',
        'quantity' => 'الكمية',
        'image' => 'الصورة',
        'category_id' => 'الفئة',
        'unit_id' => 'الوحدة',
        'debts_value' => 'قيمة الديون',
        'contact_id' => 'العميل',
        'total_value' => 'القيمة الإجمالية',
        'paid_value' => 'القيمة المدفوعة',
        'status' => 'الحالة',
        'created_at' => 'تاريخ الإنشاء',
        'updated_at' => 'تاريخ التحديث',
        'deleted_at' => 'تاريخ الحذف',
        'product_id' => 'المنتج',
        'cursor' => 'مؤشر التصفح',
        'keyword' => 'كلمة البحث',
        'city' => 'المدينة',
        'state' => 'المحافظة',
        'manager_name' => 'اسم المدير',
        'contact_phone' => 'رقم الهاتف',
        'id' => 'المعرف',
        'bill_id' => 'رقم الفاتورة',
        'items' => 'العناصر',
        'money_recovery' => 'استرجاع الأموال',
        'value' => 'القيمة',
        'created_at_from' => 'تاريخ البدء (من)',
        'created_at_to' => 'تاريخ الانتهاء (إلى)',
        'category.name' => 'اسم الفئة',
        'unit.name' => 'اسم الوحدة',
        'contact.name' => 'اسم العميل',
        'contact.store_name' => 'اسم محل العميل',
        'contact.phone_number' => 'هاتف العميل',
        'product.name' => 'اسم المنتج',
        'city.name' => 'اسم المدينة',
        'city.state' => 'محافظة المدينة',
    ],

    /*
    |--------------------------------------------------------------------------
    | رسائل التحقق المخصصة
    |--------------------------------------------------------------------------
    */

    'custom' => [
        'email' => [
            'exists' => [
                'admin' => 'البريد الإلكتروني غير مسجل في النظام للمسؤول',
                'office' => 'البريد الإلكتروني غير مسجل في النظام للمكتب',
                'user' => 'البريد الإلكتروني غير مسجل في النظام للمستخدم'
            ],
            'unique' => 'البريد الإلكتروني مستخدم بالفعل',
        ],
        'new_email' => [
            'unique' => 'البريد الإلكتروني الجديد مستخدم بالفعل',
        ],
        'otp' => [
            'digits' => 'يجب أن يتكون رمز التحقق من :digits أرقام',
            'invalid' => 'رمز التحقق غير صحيح',
        ],
        'gender' => [
            'in' => 'يجب اختيار الجنس من القائمة المحددة (ذكر أو أنثى)',
        ],
        'city_id' => [
            'exists' => 'المدينة المحددة غير موجودة',
        ],
        'state_id' => [
            'exists' => 'المحافظة المحددة غير موجودة',
        ],
        'current_password' => [
            'password_validation' => 'كلمة المرور الحالية غير صحيحة',
        ],
        'new_password' => [
            'confirmed' => 'تأكيد كلمة المرور الجديدة غير متطابق',
            'min' => 'يجب أن تحتوي كلمة المرور الجديدة على الأقل على :min أحرف',
        ],
        'image' => [
            'max' => 'يجب أن لا يتجاوز حجم الصورة :max كيلوبايت',
        ],
        'license_number' => [
            'unique' => 'رقم الترخيص مستخدم بالفعل',
        ],
        'property_type_id' => [
            'exists' => 'نوع العقار المحدد غير موجود',
        ],
        'office_id' => [
            'exists' => 'المكتب المحدد غير موجود',
        ],
        'user_id' => [
            'exists' => 'المستخدم المحدد غير موجود',
        ],
        'property_attribute_id' => [
            'exists' => 'خاصية العقار المحددة غير موجودة',
        ],
        'property_office_id' => [
            'exists' => 'مكتب العقار المحدد غير موجود',
        ],
        'currency' => [
            'in' => 'العملة المحددة غير صحيحة. يجب أن تكون Sy أو $',
        ],
        'commission_type' => [
            'in' => 'نوع العمولة المحدد غير صحيح. يجب أن يكون percentage أو fixed',
        ],
        'procedure_type' => [
            'in' => 'نوع الإجراء المحدد غير صحيح. يجب أن يكون Sale أو Daily rent أو Monthly rent أو Yearly rent',
        ],
        'ownership_type' => [
            'in' => 'نوع الملكية المحدد غير صحيح. يجب أن يكون Court Judgment أو Green Title Deed أو Judicial Decision أو Power of Attorney (POA) أو Agricultural Title Deed',
        ],
        'video' => [
            'mimes' => 'يجب أن يكون الفيديو من نوع: mp4, avi, mov, wmv',
            'max' => 'يجب أن لا يتجاوز حجم الفيديو :max كيلوبايت',
        ],
        'images' => [
            'min' => 'يجب إضافة على الأقل :min صورة',
            'max' => 'يجب أن لا تزيد عدد الصور عن :max صورة',
        ],
        'images.*' => [
            'image' => 'يجب أن تكون كل الملفات صوراً',
        ],
        'office_ids' => [
            'min' => 'يجب اختيار مكتب واحد على الأقل',
            'unique' => 'لا يمكن مشاركة العقار مع نفس المكتب أكثر من مرة',
            'limit' => 'لا يمكن مشاركة العقار مع أكثر من 5 مكاتب',
        ],
        'office_ids.*' => [
            'exists' => 'المكتب المحدد غير موجود',
            'distinct' => 'لا يمكن تكرار نفس المكتب',
        ],
        'rate' => [
            'min' => 'يجب أن يكون التقييم على الأقل :min',
            'max' => 'يجب أن لا يتجاوز التقييم :max',
        ],
        'contact_phone' => [
            'min' => 'يجب أن يكون رقم الهاتف على الأقل :min أحرف',
            'max' => 'يجب أن لا يتجاوز رقم الهاتف :max أحرف',
        ],
        'area' => [
            'numeric' => 'يجب أن تكون المساحة رقماً',
        ],
        'latitude' => [
            'numeric' => 'يجب أن يكون خط العرض رقماً',
        ],
        'longitude' => [
            'numeric' => 'يجب أن يكون خط الطول رقماً',
        ],
        'options.*.name_en' => [
            'required_if' => 'الاسم بالإنجليزية مطلوب للخيارات عندما يكون النوع select',
            'max' => 'يجب أن لا يتجاوز الاسم بالإنجليزية :max حرف',
        ],
        'options.*.name_ar' => [
            'required_if' => 'الاسم بالعربية مطلوب للخيارات عندما يكون النوع select',
            'max' => 'يجب أن لا يتجاوز الاسم بالعربية :max حرف',
        ],
        'receiver_id' => [
            'exists' => 'المستلم المحدد غير موجود',
        ]
    ],
];
