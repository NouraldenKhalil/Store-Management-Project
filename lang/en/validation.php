<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Validation Language Lines
    |--------------------------------------------------------------------------
    */

    'accepted' => 'The :attribute must be accepted.',
    'active_url' => 'The :attribute is not a valid URL.',
    'after' => 'The :attribute must be a date after :date.',
    'alpha' => 'The :attribute may only contain letters.',
    'alpha_dash' => 'The :attribute may only contain letters, numbers, and dashes.',
    'alpha_num' => 'The :attribute may only contain letters and numbers.',
    'array' => 'The :attribute must be an array.',
    'before' => 'The :attribute must be a date before :date.',
    'between' => [
        'numeric' => 'The :attribute must be between :min and :max.',
        'file' => 'The :attribute must be between :min and :max kilobytes.',
        'string' => 'The :attribute must be between :min and :max characters.',
        'array' => 'The :attribute must have between :min and :max items.',
    ],
    'boolean' => 'The :attribute field must be true or false.',
    'confirmed' => 'The :attribute confirmation does not match.',
    'date' => 'The :attribute is not a valid date.',
    'date_format' => 'The :attribute does not match the format :format.',
    'different' => 'The :attribute and :other must be different.',
    'digits' => 'The :attribute must be :digits digits.',
    'digits_between' => 'The :attribute must be between :min and :max digits.',
    'email' => 'The :attribute must be a valid email address.',
    'exists' => 'The selected :attribute is invalid.',
    'file' => 'The :attribute must be a file.',
    'filled' => 'The :attribute field is required.',
    'image' => 'The :attribute must be an image.',
    'in' => 'The selected :attribute is invalid.',
    'integer' => 'The :attribute must be an integer.',
    'ip' => 'The :attribute must be a valid IP address.',
    'json' => 'The :attribute must be a valid JSON string.',
    'max' => [
        'numeric' => 'The :attribute may not be greater than :max.',
        'file' => 'The :attribute may not be greater than :max kilobytes.',
        'string' => 'The :attribute may not be greater than :max characters.',
        'array' => 'The :attribute may not have more than :max items.',
    ],
    'min' => [
        'numeric' => 'The :attribute must be at least :min.',
        'file' => 'The :attribute must be at least :min kilobytes.',
        'string' => 'The :attribute must be at least :min characters.',
        'array' => 'The :attribute must have at least :min items.',
    ],
    'not_in' => 'The selected :attribute is invalid.',
    'numeric' => 'The :attribute must be a number.',
    'present' => 'The :attribute field must be present.',
    'regex' => 'The :attribute format is invalid.',
    'required' => 'The :attribute field is required.',
    'required_if' => 'The :attribute field is required when :other is :value.',
    'required_unless' => 'The :attribute field is required unless :other is in :values.',
    'required_with' => 'The :attribute field is required when :values is present.',
    'required_without' => 'The :attribute field is required when :values is not present.',
    'same' => 'The :attribute and :other must match.',
    'size' => [
        'numeric' => 'The :attribute must be :size.',
        'file' => 'The :attribute must be :size kilobytes.',
        'string' => 'The :attribute must be :size characters.',
        'array' => 'The :attribute must contain :size items.',
    ],
    'string' => 'The :attribute must be a string.',
    'timezone' => 'The :attribute must be a valid zone.',
    'unique' => 'The :attribute has already been taken.',
    'url' => 'The :attribute format is invalid.',

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Attributes
    |--------------------------------------------------------------------------
    */

    'attributes' => [
        'name' => 'name',
        'email' => 'email',
        'password' => 'password',
        'new_password' => 'new password',
        'confirm_password' => 'confirm password',
        'current_password' => 'current password',
        'otp' => 'OTP code',
        'first_name' => 'first name',
        'last_name' => 'last name',
        'contact_phone' => 'phone number',
        'image' => 'image',
        'gender' => 'gender',
        'birth_date' => 'birth date',
        'job' => 'job',
        'street' => 'street',
        'city_id' => 'city',
        'state_id' => 'state',
        'remember_me' => 'remember me',
        'fcm_token' => 'FCM token',
        'license_number' => 'license number',
        'license_image' => 'license image',
        'manager_name' => 'manager name',
        'manager_national_number' => 'manager national number',
        'personal_card_image' => 'personal card image',
        'property_type_id' => 'property type',
        'office_id' => 'office',
        'user_id' => 'user',
        'reason' => 'reason',
        'property_attribute_id' => 'property attribute',
        'name_en' => 'name in English',
        'name_ar' => 'name in Arabic',
        'price' => 'price',
        'currency' => 'currency',
        'commission_type' => 'commission type',
        'value' => 'value',
        'area' => 'area',
        'video' => 'video',
        'description' => 'description',
        'latitude' => 'latitude',
        'longitude' => 'longitude',
        'procedure_type' => 'procedure type',
        'ownership_type' => 'ownership type',
        'ownership_image' => 'ownership image',
        'images' => 'images',
        'property_attributes' => 'property attributes',
        'options' => 'options',
        'office_ids' => 'offices',
        'rate' => 'rating',
        'description_en' => 'description in English',
        'description_ar' => 'description in Arabic',
        'q' => 'search',
        'new_email' => 'new email',
        'receiver_id' => 'receiver',
        'message' => 'message',
        'reply' => 'reply',
        'property_office_id' => 'property office'
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Messages
    |--------------------------------------------------------------------------
    */

    'custom' => [
        'email' => [
            'exists' => [
                'admin' => 'The selected email is not registered in our system for admin.',
                'office' => 'The selected email is not registered in our system for office.',
                'user' => 'The selected email is not registered in our system for user.'
            ],
            'unique' => 'The email has already been taken.',
        ],
        'new_email' => [
            'unique' => 'The new email is already in use.',
        ],
        'otp' => [
            'digits' => 'The OTP must be :digits digits.',
            'invalid' => 'The provided OTP is invalid.',
        ],
        'gender' => [
            'in' => 'The selected gender is invalid. Valid options are Male or Female.',
        ],
        'city_id' => [
            'exists' => 'The selected city does not exist.',
        ],
        'state_id' => [
            'exists' => 'The selected state does not exist.',
        ],
        'current_password' => [
            'password_validation' => 'The current password is incorrect.',
        ],
        'new_password' => [
            'confirmed' => 'The new password confirmation does not match.',
            'min' => 'The new password must be at least :min characters.',
        ],
        'image' => [
            'max' => 'The image size must not exceed :max kilobytes.',
        ],
        'license_number' => [
            'unique' => 'The license number has already been taken.',
        ],
        'property_type_id' => [
            'exists' => 'The selected property type does not exist.',
        ],
        'office_id' => [
            'exists' => 'The selected office does not exist.',
        ],
        'user_id' => [
            'exists' => 'The selected user does not exist.',
        ],
        'property_attribute_id' => [
            'exists' => 'The selected property attribute does not exist.',
        ],
        'property_office_id' => [
            'exists' => 'The selected property office does not exist.',
        ],
        'currency' => [
            'in' => 'The selected currency is invalid. Must be Sy or $.',
        ],
        'commission_type' => [
            'in' => 'The selected commission type is invalid. Must be percentage or fixed.',
        ],
        'procedure_type' => [
            'in' => 'The selected procedure type is invalid. Must be Sale, Daily rent, Monthly rent, or Yearly rent.',
        ],
        'ownership_type' => [
            'in' => 'The selected ownership type is invalid. Must be Court Judgment, Green Title Deed, Judicial Decision, Power of Attorney (POA), or Agricultural Title Deed.',
        ],
        'video' => [
            'mimes' => 'The video must be a file of type: mp4, avi, mov, wmv.',
            'max' => 'The video must not exceed :max kilobytes.',
        ],
        'images' => [
            'min' => 'At least :min images are required.',
            'max' => 'The images may not have more than :max items.',
        ],
        'images.*' => [
            'image' => 'Each file must be an image.',
        ],
        'office_ids' => [
            'min' => 'At least one office must be selected.',
            'unique' => 'The property cannot be shared with the same office more than once.',
            'limit' => 'The property cannot be shared with more than 5 offices.',
        ],
        'office_ids.*' => [
            'exists' => 'The selected office does not exist.',
            'distinct' => 'The office field has a duplicate value.',
        ],
        'rate' => [
            'min' => 'The rating must be at least :min.',
            'max' => 'The rating may not be greater than :max.',
        ],
        'contact_phone' => [
            'min' => 'The phone number must be at least :min characters.',
            'max' => 'The phone number may not be greater than :max characters.',
        ],
        'area' => [
            'numeric' => 'The area must be a number.',
        ],
        'latitude' => [
            'numeric' => 'The latitude must be a number.',
        ],
        'longitude' => [
            'numeric' => 'The longitude must be a number.',
        ],
        'options.*.name_en' => [
            'required_if' => 'The English name is required for options when type is select.',
            'max' => 'The English name may not be greater than :max characters.',
        ],
        'options.*.name_ar' => [
            'required_if' => 'The Arabic name is required for options when type is select.',
            'max' => 'The Arabic name may not be greater than :max characters.',
        ],
        'receiver_id' => [
            'exists' => 'The selected receiver does not exist.',
        ]
    ],
];
