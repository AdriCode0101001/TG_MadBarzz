<?php

return [

    'accepted' => 'El campo :attribute debe ser aceptado.',

    'active_url' => 'El campo :attribute no es una URL válida.',

    'after' => 'El campo :attribute debe ser una fecha después de :date.',

    'after_or_equal' => 'El campo :attribute debe ser una fecha después o igual a :date.',

    'alpha' => 'El campo :attribute solo puede contener letras.',

    'alpha_dash' => 'El campo :attribute solo puede contener letras, números, guiones y guiones bajos.',

    'alpha_num' => 'El campo :attribute solo puede contener letras y números.',

    'array' => 'El campo :attribute debe ser un arreglo.',

    'before' => 'El campo :attribute debe ser una fecha antes de :date.',

    'before_or_equal' => 'El campo :attribute debe ser una fecha antes o igual a :date.',

    'between' => [

        'numeric' => 'El campo :attribute debe estar entre :min y :max.',

        'file' => 'El archivo :attribute debe estar entre :min y :max kilobytes.',

        'string' => 'El campo :attribute debe estar entre :min y :max caracteres.',

        'array' => 'El arreglo :attribute debe tener entre :min y :max elementos.',

    ],

    'boolean' => 'El campo :attribute debe ser verdadero o falso.',

    'confirmed' => 'La confirmación del campo :attribute no coincide.',

    'date' => 'El campo :attribute no es una fecha válida.',

    'date_equals' => 'El campo :attribute debe ser una fecha igual a :date.',

    'date_format' => 'El campo :attribute no coincide con el formato :format.',

    'different' => 'Los campos :attribute y :other deben ser diferentes.',

    'digits' => 'El campo :attribute debe ser de :digits dígitos.',

    'digits_between' => 'El campo :attribute debe tener entre :min y :max dígitos.',

    'dimensions' => 'El campo :attribute tiene dimensiones de imagen no válidas.',

    'distinct' => 'El campo :attribute tiene un valor duplicado.',

    'email' => 'El campo :attribute debe ser una dirección de correo electrónico válida.',

    'ends_with' => 'El campo :attribute debe terminar con uno de los siguientes: :values.',

    'exists' => 'El campo :attribute seleccionado es inválido.',

    'file' => 'El campo :attribute debe ser un archivo.',

    'filled' => 'El campo :attribute es obligatorio.',

    'gt' => [

        'numeric' => 'El campo :attribute debe ser mayor que :value.',

        'file' => 'El archivo :attribute debe ser mayor que :value kilobytes.',

        'string' => 'El campo :attribute debe ser mayor que :value caracteres.',

        'array' => 'El arreglo :attribute debe tener más de :value elementos.',

    ],

    'gte' => [

        'numeric' => 'El campo :attribute debe ser mayor o igual que :value.',

        'file' => 'El archivo :attribute debe ser mayor o igual que :value kilobytes.',

        'string' => 'El campo :attribute debe ser mayor o igual que :value caracteres.',

        'array' => 'El arreglo :attribute debe tener :value elementos o más.',

    ],

    'image' => 'El campo :attribute debe ser una imagen.',

    'in' => 'El campo :attribute seleccionado es inválido.',

    'in_array' => 'El campo :attribute no existe en :other.',

    'integer' => 'El campo :attribute debe ser un número entero.',

    'ip' => 'El campo :attribute debe ser una dirección IP válida.',

    'ipv4' => 'El campo :attribute debe ser una dirección IPv4 válida.',

    'ipv6' => 'El campo :attribute debe ser una dirección IPv6 válida.',

    'json' => 'El campo :attribute debe ser una cadena JSON válida.',

    'lt' => [

        'numeric' => 'El campo :attribute debe ser menor que :value.',

        'file' => 'El archivo :attribute debe ser menor que :value kilobytes.',

        'string' => 'El campo :attribute debe ser menor que :value caracteres.',

        'array' => 'El arreglo :attribute debe tener menos de :value elementos.',

    ],

    'lte' => [

        'numeric' => 'El campo :attribute debe ser menor o igual que :value.',

        'file' => 'El archivo :attribute debe ser menor o igual que :value kilobytes.',

        'string' => 'El campo :attribute debe ser menor o igual que :value caracteres.',

        'array' => 'El arreglo :attribute no debe tener más de :value elementos.',

    ],

    'max' => [

        'numeric' => 'El campo :attribute no debe ser mayor que :max.',

        'file' => 'El archivo :attribute no debe ser mayor que :max kilobytes.',

        'string' => 'El campo :attribute no debe ser mayor que :max caracteres.',

        'array' => 'El arreglo :attribute no debe tener más de :max elementos.',

    ],

    'mimes' => 'El campo :attribute debe ser un archivo de tipo: :values.',

    'mimetypes' => 'El campo :attribute debe ser un archivo de tipo: :values.',

    'min' => [

        'numeric' => 'El campo :attribute debe ser al menos :min.',

        'file' => 'El archivo :attribute debe tener al menos :min kilobytes.',

        'string' => 'El campo :attribute debe tener al menos :min caracteres.',

        'array' => 'El arreglo :attribute debe tener al menos :min elementos.',

    ],

    'not_in' => 'El campo :attribute seleccionado es inválido.',

    'not_regex' => 'El formato del campo :attribute es inválido.',

    'numeric' => 'El campo :attribute debe ser un número.',

    // Mensajes de la regla Password (ver AppServiceProvider).
    'password' => [
        'letters' => 'La contraseña debe incluir al menos una letra.',
        'mixed' => 'La contraseña debe incluir mayúsculas y minúsculas.',
        'numbers' => 'La contraseña debe incluir al menos un número.',
        'symbols' => 'La contraseña debe incluir al menos un símbolo.',
        'uncompromised' => 'Esa contraseña apareció en filtraciones conocidas. Elegí otra.',
    ],
    'current_password' => 'La contraseña actual es incorrecta.',

    'present' => 'El campo :attribute debe estar presente.',

    'regex' => 'El formato del campo :attribute es inválido.',

    'required' => 'El campo :attribute es obligatorio.',

    'required_if' => 'El campo :attribute es obligatorio cuando :other es :value.',

    'required_unless' => 'El campo :attribute es obligatorio a menos que :other esté en :values.',

    'required_with' => 'El campo :attribute es obligatorio cuando :values está presente.',

    'required_with_all' => 'El campo :attribute es obligatorio cuando :values están presentes.',

    'required_without' => 'El campo :attribute es obligatorio cuando :values no está presente.',

    'required_without_all' => 'El campo :attribute es obligatorio cuando ninguno de :values están presentes.',

    'same' => 'Los campos :attribute y :other deben coincidir.',

    'size' => [

        'numeric' => 'El campo :attribute debe ser :size.',

        'file' => 'El archivo :attribute debe tener :size kilobytes.',

        'string' => 'El campo :attribute debe tener :size caracteres.',

        'array' => 'El arreglo :attribute debe contener :size elementos.',

    ],

    'starts_with' => 'El campo :attribute debe comenzar con uno de los siguientes: :values.',

    'string' => 'El campo :attribute debe ser una cadena de caracteres.',

    'timezone' => 'El campo :attribute debe ser una zona horaria válida.',

    'unique' => 'El campo :attribute ya ha sido tomado.',

    'uploaded' => 'El archivo :attribute no se pudo subir.',

    'url' => 'El formato del campo :attribute es inválido.',

    'uuid' => 'El campo :attribute debe ser un UUID válido.',

    /*
|--------------------------------------------------------------------------
| Nombres de atributos personalizados
|--------------------------------------------------------------------------
|
| Para que los mensajes genéricos de arriba lean con el nombre real en
| español en vez del nombre técnico del campo (ej. "email", "rol_id").
|
*/
    'attributes' => [
        'password' => 'contraseña',
        'password_confirmation' => 'confirmación de contraseña',
        'ci' => 'cédula de identidad',
        'telefono' => 'teléfono',
        'telefono_numero' => 'teléfono',
        'telefono_codigo' => 'código de país',
        'email' => 'correo electrónico',
        'punto_atencion' => 'punto de atención',
        'name' => 'nombre de usuario',
        'nombre_completo' => 'nombres',
        'apellido_paterno' => 'apellido paterno',
        'apellido_materno' => 'apellido materno',
        'fecha_nacimiento' => 'fecha de nacimiento',
        'genero' => 'género',
        'rol_id' => 'rol',
        'id_sede' => 'sede',
        'id_cliente' => 'cliente',
        'id_membresia' => 'membresía',
        'id_descuento' => 'descuento',
        'metodo_pago' => 'método de pago',
        'fecha_inicio' => 'fecha de inicio',
        'fecha_fin' => 'fecha de fin',
        'fecha_vencimiento' => 'fecha de vencimiento',
        'titulo' => 'título',
        'descripcion' => 'descripción',
        'imagen' => 'imagen',
        'tutor_nombre' => 'nombre del tutor',
        'tutor_ci' => 'cédula de identidad del tutor',
    ],

    /*
|--------------------------------------------------------------------------
| Mensajes personalizados por campo
|--------------------------------------------------------------------------
|
| Hallazgo 6.5 de la auditoría de seguridad: mensaje explícito y claro
| cuando la contraseña no llega al mínimo, en vez del genérico
| "El campo contraseña debe tener al menos 8 caracteres."
|
*/
    'custom' => [
        // Duplicados: mensajes en lenguaje llano, sin el nombre técnico del campo.
        'ci' => [
            'unique' => 'La cédula de identidad ya está registrada.',
        ],
        'telefono' => [
            'unique' => 'El teléfono ya está registrado.',
        ],
        'email' => [
            'unique' => 'El correo electrónico ya está registrado.',
        ],
        'name' => [
            'unique' => 'El nombre de usuario ya está en uso.',
        ],
        'password' => [
            'min' => 'La contraseña debe tener al menos :min caracteres.',
            'min.string' => 'La contraseña debe tener al menos :min caracteres.',
        ],
        'current_password' => [
            'required' => 'Ingresá tu contraseña actual para confirmar el cambio.',
            'current_password' => 'La contraseña actual es incorrecta.',
        ],
        'cf-turnstile-response' => [
            'required' => 'Completá la verificación de seguridad.',
        ],
        'precio' => [
            'gt' => 'El precio debe ser mayor a cero.',
        ],
    ],

];
