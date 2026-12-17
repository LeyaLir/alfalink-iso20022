# xmldsig — платёжки ISO 20022 с XML-подписью

**Архив, 2020.** PHP-пакет для создания платёжных поручений и запроса выписок в формате ISO 20022 XML (`pain.001.001.06`, `camt.060.001.03`) с подписью XMLDSig. Писался для интеграции с Альфа-Линк (Альфа-Банк).

## Состав

- `bankdocuments.php` — классы `BankDocuments`, `BankPaymentOrder`, `BankPaymentOrderPackage`, `BankStatementRequest`, `RequestResult`.
- `*.xsd` — схемы ISO 20022.
- `xmldsig/` — библиотека подписи и проверки XML из [selective-php/xmldsig](https://github.com/selective-php/xmldsig) (MIT, © odan), см. [LICENSE.selective](LICENSE.selective).
- `Install.md`, `Overview.md`, `Doxyfile` — установка, описание классов, документация.

## Пример

- `example.php` — полный цикл: платёжное поручение, подпись, отправка в Альфа-Линк, проверка статуса, запрос и получение выписки.
- `samplepo.xml` — пример пакета платёжных поручений `pain.001.001.06`: платёж физлицу и платёж организации, с комментариями к номерам реквизитов.

Все реквизиты в примерах выдуманы: «Ромашка», «Василёк», Иванов И. И., ИНН и счета вида `7700000009` и `40702810800000000001` с верными контрольными суммами. Настоящие только публичные БИК и корсчёт Альфа-Банка. Логин, пароль Альфа-Линк, отпечаток сертификата и PIN контейнера заданы заглушками в начале `example.php`.

Подпись по ГОСТ требует КриптоПро CSP с расширением для PHP. Описание классов — в [Overview.md](Overview.md) и в документации Doxygen.

## English

**Archive (2020).** A PHP package that builds ISO 20022 payment orders and statement requests with XMLDSig signatures, written for Alfa-Bank's Alfa-Link. Includes the selective-php/xmldsig library (MIT). GOST signatures need CryptoPro CSP for PHP. `example.php` and `samplepo.xml` use made-up requisites with valid checksums; credentials are placeholders.

## Лицензия

MIT, см. [LICENSE](LICENSE); `xmldsig/` — MIT, © odan.
