#!/usr/bin/php
<?php

require_once __DIR__.'/bankdocuments.php';

//Задаем общие для сценария хеш сертиифката и пинкод контейнера закрытого ключа
$cert_hash = 'SHA1_THUMBPRINT_OF_YOUR_CERTIFICATE';
$cert_pin = 'CONTAINER_PIN';

//Инициализируем генератор XML для подписей средствами КриптоПро
$doc = new \BankDocuments(\BankDocuments::CryptoPro);
//Устанавливаем логин и пароль от веб сервиса
$doc->login = 'ALFA_LINK_LOGIN';
$doc->password = 'ALFA_LINK_PASSWORD';

 $error = $doc->getPaymentOrderStatus('PAYMENT_ORDER_ID'); // known order
 print_r($error);

 $error = $doc->getPaymentOrderStatus('0000000000'); // unknown order
 print_r($error);

 exit(0);

//Создаем пакет платежных поручений
$payments = new \BankPaymentOrderPackage();

//Создаем экземпляр платежного поручения
$payment = new \BankPaymentOrder();

//Заполняем платежку (смотрите комментарии к полям ПП)
$payment->Amount = 100.54;
$payment->Destination = 'Оплата по договору №1 от 01.01.2020';

$payment->Payer = 'Общество с ограниченной ответственностью "Ромашка"';
$payment->PayerINN = '7700000009';
//$payment->PayerKPP = '';
$payment->PayerBIK = '044525593';
$payment->PayerBankName = 'АО "АЛЬФА-БАНК" Г МОСКВА';
$payment->PayerBankAccount = '30101810200000000593';
$payment->PayerAccount = '40702810800000000001';

$payment->Paying = 'ИВАНОВ ИВАН ИВАНОВИЧ';
// $payment->Paying = 'ПЕТРОВ ПЁТР ПЕТРОВИЧ';
$payment->PayingINN = '770000000082';
//$payment->PayingKPP = '770001001';
$payment->PayingBIK = '044525593';
$payment->PayingBankName = 'АО "АЛЬФА-БАНК", Г МОСКВА';
$payment->PayingBankAccount = '30101810200000000593';
$payment->PayingAccount = '40817810600000000002';
$payment->Ref = 0;
$payment->TaxType = BankPaymentOrder::VTNA;

//Добавляем платежное поручение к пакету ПП
$payments->PaymentOrders[] = $payment;

//Создаем XML пакета платежных поручений
$XmlPO = $doc->newPaymentOrder($payments);

//Добавляем подпись указывая отпечаток сертификата и пинкод от контейнера закрытого ключа
$signedXmlPO = $doc->addSignature($XmlPO, $cert_hash, $cert_pin);
printf($signedXmlPO);

//Сохраняем отправляемую платежку (для диагностики)
file_put_contents('po.xml', $signedXmlPO);

printf("\nОтправляем платежное поручение в банк\n");

//Проводим валидацию XML (не обазятально)
$dom = new \DOMDocument();
$dom->loadXML($signedXmlPO);
libxml_clear_errors();
if($dom->schemaValidate('pain.001.001.06.xsd')) {
    //Если схема валидна - отправляем пакет платежек
    $result = $doc->sendPaymentOrder($signedXmlPO);
    //Распечатываем на экран результат выполнения запроса
    print_r($result);
} else {
    //Печатаем все ошибки валидации XML
    $errors = libxml_get_errors();
    foreach($errors as $error) {
        $code = 'Unknown';
        switch($error->level) {
            case LIBXML_ERR_WARNING: $code = 'Warning'; break;
            case LIBXML_ERR_ERROR: $code = 'Error'; break;
            case LIBXML_ERR_FATAL: $code = 'Fatal'; break;
            case LIBXML_ERR_NONE: $code = 'None'; break;
        }
        printf("%s: %s\n", $code, $error->code);
    }
}

//Подготавливаем запрос выписки по счету за последние сутки
$statementrequest = new \BankStatementRequest();
$statementrequest->Account = $payment->PayerAccount;
$statementrequest->Org = $payment->Payer;
$statementrequest->DateFrom->sub(new \DateInterval('P1M'));

//Получаем XML запроса выписки
$statementrequestXml = $doc->newStatementRequest($statementrequest);

//Подписываем XML
$signedStatementrequestXml = $doc->addSignature($statementrequestXml, $cert_hash, $cert_pin);

printf("\nПодписанный запрос выписки:\n%s\n", $signedStatementrequestXml);

//Проводим валидацию XML (не обазятально)
$dom = new \DOMDocument();
$dom->loadXML($signedStatementrequestXml);
libxml_clear_errors();
if($dom->schemaValidate('camt.060.001.03.xsd')) {
    $result = $doc->requestStatement($signedStatementrequestXml);
    printf("Результат запроса выписки:\n");
    print_r($result);
} else {
    //Печатаем все ошибки валидации XML
    $errors = libxml_get_errors();
    foreach($errors as $error) {
        $code = 'Unknown';
        switch($error->level) {
            case LIBXML_ERR_WARNING: $code = 'Warning'; break;
            case LIBXML_ERR_ERROR: $code = 'Error'; break;
            case LIBXML_ERR_FATAL: $code = 'Fatal'; break;
            case LIBXML_ERR_NONE: $code = 'None'; break;
        }
        printf("%s: %s\n", $code, $error->code);
    }
}

printf("Ждем 30 секунд\n");
//Ждем 30 секунд
sleep(30);

//Получаем статус платежного поручения
$result = $doc->getPaymentOrderStatus($payments->MessageID);
//$result = $doc->getPaymentOrderStatus(null,'REQUEST_ID');
printf("Статус ПП:\n");
print_r($result);

printf("Запрашиваем результат выписки:\n");
$result = $doc->getStatement($statementrequest->MessageID);
//$result = $doc->getStatement('REQUEST_ID');
printf("Результат получения выписки:\n");
print_r($result);

?>
