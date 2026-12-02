<?php

return [
    'clients' => [
        'title' => 'Отчет',
        'branch' => 'Филиал',
        'date' => 'Дата',
        'period' => 'за :count',
        'empty' => 'Для данного типа отчета клиентов не найдено.',
        'days' => ':count сутки|:count суток|:count суток',
        'table' => [
            'sheet_title' => 'Отчет по клиентам',
            'no_name' => 'Без имени',
            'no_data' => '—',
            'link_tooltip' => 'Открыть карточку клиента',
            'header' => [
                'name' => 'Имя',
                'phone' => 'Телефон',
                'services' => 'Оказанные услуги',
                'other_branch_services' => 'Услуги в другом филиале',
                'date' => 'Дата посещения',
                'partner' => 'Филиал',
                'link' => 'Ссылка на карточку клиента',
            ],
        ],
    ],
    'company_staff' => [
        'not_specified' => 'Не указано',
        'specialization_not_specified' => 'Не указана',
        'phone_not_specified' => 'Не указан',

        'created_header' => 'Добавлен новый сотрудник.',
        'updated_header' => 'Изменены данные сотрудника.',

        'branch' => 'Филиал: :branch',
        'name' => 'Имя: :name',
        'specialization' => 'Специализация: :specialization',
        'phone' => 'Телефон: :phone',

        'fields' => [
            'name' => 'Имя',
            'specialization' => 'Специализация',
            'phone' => 'Телефон',
            'status' => 'Статус',
        ],

        'status' => [
            'fired' => 'Уволен',
            'working' => 'Работает',
        ],
    ],
    'missed_call' => [
        'branch' => 'Куда звонили: :branch',
        'caller' => 'Кто звонил: :phone :name',
        'datetime' => 'Время звонка :datetime',
        'duration' => 'Длительность звонка: :duration сек.',
    ],
    'daily_missed_call' => [
        'title' => 'Отчет по входящим звонкам за :date',
        'header' => 'Филиал: Принято / Пропущено / Всего звонков',
        'item' => ':branch: :accepted / :missed / :total',
    ],
    'salary_scheme' => [
        'added_header' => 'Добавлено правило расчёта',
        'updated_header' => 'Изменено правило расчёта',
        'deleted_header' => 'Удалено правило расчёта',

        'branch' => 'Филиал: :branch',
        'title' => 'Название: :title',
        'title_changed' => 'Название: :old ➔ :new',

        'no_active_schemes' => 'В филиале :branch не было найдено ни одного правила расчёта.',
        'link' => '<a href=":url">Открыть в YClients</a>',

        'yes' => 'Да',
        'no' => 'Нет',

        'fields' => [
            'fix_for_period' => 'Окладная часть',
            'min_salary_fix' => 'Гарантированный минимум',
            'retro_bonus_percent' => 'Процент от оборота',
            'service_value' => 'Процент от услуги',
            'goods_value' => 'Товары',
            'is_use_discount' => 'Учитывать скидки',
            'service_rules_changed' => 'Изменены детали расчёта услуг',
            'goods_rules_changed'   => 'Изменены детали расчёта товаров',
        ],

        'period' => [
            'hour' => 'в час',
            'day' => 'в день',
            'month' => 'в месяц',
        ],
        'min_salary_period' => [
            'day' => 'в день',
            'month' => 'в месяц',
        ],
        'retro_bonus_target' => [
            'services' => 'за оказание услуг',
            'goods' => 'за продажу товаров',
            'both' => 'за оказание услуг и продажу товаров',
        ],
    ],
];
