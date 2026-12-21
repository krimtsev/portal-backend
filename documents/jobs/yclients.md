# Задачи

## YClients

### Глобальный запуск задач синхронизации YClients
```
php artisan yclients:sync-all
```

Запускает задачи в обработку
```
yclients:sync-staff-work-days
yclients:sync-comments
yclients:sync-records
yclients:sync-transactions
yclients:sync-storage-transactions
```

ключи
> --date= : Конкретный день в формате YYYY-MM-DD  
> --month= : Полный месяц в формате YYYY-MM  
> --company_id= : Конкретный ID компании из YClients (yclients_id)

### Синхронизация комментариев
```
php artisan yclients:sync-comments
```

ключи
> --date= : Конкретный день в формате YYYY-MM-DD  
> --month= : Полный месяц в формате YYYY-MM  
> --company_id= : Конкретный ID компании из YClients (yclients_id)

### Синхронизация списка записей компании
```
php artisan yclients:sync-records
```

ключи
> --date= : Конкретный день в формате YYYY-MM-DD  
> --month= : Полный месяц в формате YYYY-MM  
> --company_id= : Конкретный ID компании из YClients (yclients_id)

### Синхронизация товарных транзакций компании
```
php artisan yclients:sync-storage-transactions
```

ключи
> --date= : Конкретный день в формате YYYY-MM-DD  
> --month= : Полный месяц в формате YYYY-MM  
> --company_id= : Конкретный ID компании из YClients (yclients_id)

### Синхронизация транзакций компании
```
php artisan yclients:sync-transactions
```

ключи
> --date= : Конкретный день в формате YYYY-MM-DD  
> --month= : Полный месяц в формате YYYY-MM  
> --company_id= : Конкретный ID компании из YClients (yclients_id)

### Синхронизация сотрудников которые работали
```
php artisan yclients:sync-staff-work-days
```

ключи
> --date= : Конкретный день в формате YYYY-MM-DD  
> --month= : Полный месяц в формате YYYY-MM  
> --company_id= : Конкретный ID компании из YClients (yclients_id)

### Синхронизация сотрудников компании
```
php artisan yclients:sync-company-staff
```

ключи
> --company_id= : Конкретный ID компании из YClients (yclients_id)

### Синхронизация основных показателей компании за месяц
```
php artisan yclients:sync-company-month-stats
```

ключи
> --month= : Полный месяц в формате YYYY-MM  
> --company_id= : Конкретный ID компании из YClients (yclients_id)

### Синхронизация статистики по сотрудникам за месяц
```
php artisan yclients:sync-staff-month-stats
```

ключи
> --month= : Полный месяц в формате YYYY-MM  
> --company_id= : Конкретный ID компании из YClients (yclients_id)

### Синхронизация списка расчета Заработной оплаты
```
php artisan yclients:sync-salary-schemes
```

ключи
> --company_id= : Конкретный ID компании из YClients (yclients_id)
> --silent : Не отправлять уведомления


### Подсчет возвращаемости по филиалам и сотрудникам списка расчета из локальных данных yc_records
```
php artisan yclients:compute-retention
```

ключи
> --month= : Полный месяц в формате YYYY-MM
> --company_id= : Конкретный ID компании из YClients (yclients_id)
