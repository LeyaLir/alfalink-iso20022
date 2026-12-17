<?php

/**
 * @author Баталин Иван Анатольевич
 * @copyright 2020 ООО "Открытые Автоматизированные Системы"
 *
 * Класс для формирования, подписания и проверки ЭП банковских документов в формате XML
 *
 * @example test.php Пример формирования платежного поручения
 */

class BankDocuments {
  const OpenSSL = 1; //* Криптопровайдер Open/Libre SSL
  const CryptoPro = 2; //* Криптопровайдер КриптоПро CSP

  const DemoServer = 'https://grampus-int.alfabank.ru';

  private $server; //* Сервер для отправки запросов
  private $engine; //* Используемый механизм подписания и проверки ЭП

  /**
   * Конструктор класса, определяет используемый механизм подписания и проверки подписи
   *
   * @param integer $engine Идентификатор механизма подписания и проверки ЭП
   * @param string $server Адрес сервера отправки запросов, по умолчанию - тестовый стенд альфабанка
   */
  public function __construct(int $engine = self::OpenSSL, string $server = self::DemoServer) {
    $this->engine = $engine;
    $this->server = $server;
  }

  /**
   * Добавляет подпись к XML банковскому документу
   *
   * @param string $xmldata Текстовые данные XML документа
   * @param string $certificate Путь к файлу в формате PFX или отпечаток сертификата ЭП
   * @param string $pincode Пин-Код от ключевого контейнера
   * @return string Подписанный XML банковского документа
   */
  public function addSignature(string $xmldata, string $certificate, string $pincode) {
    $signer = new \Selective\XmlDSig\XmlSigner();
    if($this->engine==self::CryptoPro) {
      $signer->setSignatureContainer($certificate, $pincode);
    } else {
      $signer->loadPfxFile($certificate, $pincode);
    }

    $signer->signnode = 'SngtrSt';
    $signer->signprefix = 'ds';
    $signer->extratransform = array('alg' => "http://www.w3.org/2002/06/xmldsig-filter2", 'value' => 
        '<dsig-xpath:XPath xmlns:dsig-xpath="http://www.w3.org/2002/06/xmldsig-filter2" Filter="subtract">//ds:Signature</dsig-xpath:XPath>');
    $signedData = $signer->signXml($xmldata);

    return $signedData;
  }

  /**
   * Проверяет подписи XML банковского документа, возвращает массив со статусами подписей
   *
   * @param string $xmldata Текстовые данные XML документа
   * @return array Массив статусов подписей
   */
  public function verifySignature(string $xmldata) {
    $results = array();
    $sd = new CPSignedXml();
    $sd->set_SignatureType(2);
    $sd->set_Content($xmldata);
    $doc = new \DOMDocument();
    $doc->loadXML($xmldata);
    $xpath = new \DOMXPath($doc);
    $signatures = $xpath->query("//*[local-name()='Signature']");
    $i = 1;
    foreach($signatures as $signature) {
      $tmpdoc = new \DOMDocument();
      $tmpdoc->loadXML($xmldata);
      $tmpxpath = new \DOMXPath($tmpdoc);
      $tmpsignatures = $xpath->query("//*[local-name()='Signature']");
      $j = 1;
      foreach($tmpsignatures as $delsignature) {
        if($i!=$j) $delsignature->parentNode->removeChild($delsignature);
        $j++;
      }
      $tempXml = $tmpdoc->saveXML();
      try {
        $sd->Verify($tempXml, "//*[local-name()='Signature' and position()=last()]");
        $results[] = true;
      } catch(\Exception $e) {
        $results[] = false;
      }
      $i++;
      unset($tmpdoc);
      unset($tmpxpath);
    }
    return $results;
  }

  /**
   * Создает XML документ запроса выписки
   *
   * @param BankStatementRequest $statementrequest Запрос выписки с банка
   * @return string Сформированное платежное поручение в формате XML
   */
  public function newStatementRequest(BankStatementRequest $statementrequest) {
    $doc = new \DOMDocument('1.0', 'utf-8');
    $root = $doc->createElementNS('urn:iso:std:iso:20022:tech:xsd:camt.060.001.03', 'Document');
    $root->setAttributeNS('http://www.w3.org/2000/xmlns/' ,'xmlns:ds', 'http://www.w3.org/2000/09/xmldsig#');
    $doc->appendChild($root);
    
    $content = $doc->createElement('AcctRptgReq');
    $root->appendChild($content);

    $header = $doc->createElement('GrpHdr');
    $content->appendChild($header);

    $header->appendChild($doc->createElement('MsgId', $statementrequest->MessageID));
    $header->appendChild($doc->createElement('CreDtTm', $statementrequest->CreationTime->format('Y-m-d\TH:i:s')));

    $request = $doc->createElement('RptgReq');
    $content->appendChild($request);

    $request->appendChild($doc->createElement('Id', $statementrequest->PacketID));
    $request->appendChild($doc->createElement('ReqdMsgNmId', BankStatementRequest::StatementReqConstant));

    $account = $doc->createElement('Acct');
    $request->appendChild($account);

    $accountId = $doc->createElement('Id');
    $account->appendChild($accountId);

    $accountIdOther = $doc->createElement('Othr');
    $accountId->appendChild($accountIdOther);

    $accountIdOther->appendChild($doc->createElement('Id', $statementrequest->Account));

    $accountowner = $doc->createElement('AcctOwnr');
    $request->appendChild($accountowner);

    $accountownerPty = $doc->createElement('Pty');
    $accountowner->appendChild($accountownerPty);

    $accountownerPty->appendChild($doc->createElement('Nm', $statementrequest->Org));

    $requestPeriod = $doc->createElement('RptgPrd');
    $request->appendChild($requestPeriod);

    $requestPeriodDt = $doc->createElement('FrToDt');
    $requestPeriodDt->appendChild($doc->createElement('FrDt', $statementrequest->CreationTime->format('Y-m-d')));
    $requestPeriodDt->appendChild($doc->createElement('ToDt', $statementrequest->CreationTime->format('Y-m-d')));   
    $requestPeriod->appendChild($requestPeriodDt);

    $requestPeriodTm = $doc->createElement('FrToTm');
    $requestPeriodTm->appendChild($doc->createElement('FrTm', $statementrequest->CreationTime->format('H:i:s')));
    $requestPeriodTm->appendChild($doc->createElement('ToTm', $statementrequest->CreationTime->format('H:i:s')));   
    $requestPeriod->appendChild($requestPeriodTm);

    $requestPeriod->appendChild($doc->createElement('Tp', BankStatementRequest::StatementAllConstant));

    $signatures = $doc->createElement('SplmtryData');
    $content->appendChild($signatures);

    $envelope = $doc->createElement('Envlp');
    $signatures->appendChild($envelope);

    $signaturestring = $doc->createElement('SngtrSt');
    $envelope->appendChild($signaturestring);

    return $doc->saveXML();
  }

  /**
   * Создает XML документ платежного поручения
   *
   * @param BankPaymentOrderPackage $paymentorder Платежное поручение
   * @return string Сформированное платежное поручение в формате XML
   */
  public function newPaymentOrder(BankPaymentOrderPackage $paymentorder) {
    $doc = new \DOMDocument('1.0', 'utf-8');
    $root = $doc->createElementNS('urn:iso:std:iso:20022:tech:xsd:pain.001.001.06', 'Document');
    $root->setAttributeNS('http://www.w3.org/2000/xmlns/' ,'xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
    $root->setAttributeNS('http://www.w3.org/2000/xmlns/' ,'xmlns:ds', 'http://www.w3.org/2000/09/xmldsig#');
    $doc->appendChild($root);
    
    $content = $doc->createElement('CstmrCdtTrfInitn');
    $root->appendChild($content);
    
    $header = $doc->createElement('GrpHdr');
    $content->appendChild($header);

    $payments = $doc->createElement('PmtInf');
    $content->appendChild($payments);

    $totalAmount = 0;

    $header->appendChild($doc->createElement('MsgId', $paymentorder->MessageID));
    $header->appendChild($doc->createElement('CreDtTm', $paymentorder->CreationTime->format('Y-m-d\TH:i:s')));
    $header->appendChild($doc->createElement('NbOfTxs', count($paymentorder->PaymentOrders)));

    $payments->appendChild($doc->createElement('PmtInfId', $paymentorder->PacketID));
    $payments->appendChild($doc->createElement('PmtMtd', $paymentorder->PaymentMethod));
    $payments->appendChild($doc->createElement('NbOfTxs', count($paymentorder->PaymentOrders)));
    $payments->appendChild($doc->createElement('ReqdExctnDt', $paymentorder->CreationTime->format('Y-m-d')));

    $_payerInfo = new stdClass;

    foreach($paymentorder->PaymentOrders as $order) {
        $_payerInfo->Payer = $order->Payer;
        $_payerInfo->PayerINN = $order->PayerINN;
        $_payerInfo->PayerKPP = $order->PayerKPP;
        $_payerInfo->PayerAccount = $order->PayerAccount;
        $_payerInfo->PayerBIK = $order->PayerBIK;
        $_payerInfo->PayerBankName = $order->PayerBankName;
        $_payerInfo->PayerBankAccount = $order->PayerBankAccount;
    }

    $payer = $doc->createElement('Dbtr');
    $payments->appendChild($payer);

    if(mb_strlen($_payerInfo->Payer)>140) {
      $payerExtended = $doc->createElement('CtctDtls');
      $payer->appendChild($payerExtended);
      $payerExtended->appendChild($doc->createElement('Nm', $_payerInfo->Payer));
    } else {
      $payer->appendChild($doc->createElement('Nm', $_payerInfo->Payer));
    }

    $payerId = $doc->createElement('Id');
    $payer->appendChild($payerId);

    $payerOrgId = $doc->createElement('OrgId');
    $payerId->appendChild($payerOrgId);

    $payerOrgIdOther = $doc->createElement('Othr');
    $payerOrgId->appendChild($payerOrgIdOther);

    $payerOrgIdOther->appendChild($doc->createElement('Id', $_payerInfo->PayerINN));

    $payerSchemeName = $doc->createElement('SchmeNm');
    $payerOrgIdOther->appendChild($payerSchemeName);

    $payerSchemeNameCd = $doc->createElement('Cd', 'TXID');
    $payerSchemeName->appendChild($payerSchemeNameCd);

    $payerAccount = $doc->createElement('DbtrAcct');
    $payments->appendChild($payerAccount);

    $payerAccountId = $doc->createElement('Id');
    $payerAccount->appendChild($payerAccountId);

    $payerAccountIdOther = $doc->createElement('Othr');
    $payerAccountId->appendChild($payerAccountIdOther);

    $payerAccountIdOther->appendChild($doc->createElement('Id', $_payerInfo->PayerAccount));

    $payerAccountSchemeName = $doc->createElement('SchmeNm');
    $payerAccountIdOther->appendChild($payerAccountSchemeName);

    $payerAccountSchemeNameCd = $doc->createElement('Cd', 'BBAN');
    $payerAccountSchemeName->appendChild($payerAccountSchemeNameCd);

    $payerAccountCcy = $doc->createElement('Ccy', ($order->MoneyCode)?($order->MoneyCode):'RUB');
    $payerAccount->appendChild($payerAccountCcy);

    $payerBank = $doc->createElement('DbtrAgt');
    $payments->appendChild($payerBank);

    $payerBankInfo = $doc->createElement('FinInstnId');
    $payerBank->appendChild($payerBankInfo);

    $payerBankMbr = $doc->createElement('ClrSysMmbId');
    $payerBankInfo->appendChild($payerBankMbr);

    $payerBankSysId = $doc->createElement('ClrSysId');
    $payerBankMbr->appendChild($payerBankSysId);

    $payerBankSysId->appendChild($doc->createElement('Cd', 'RUCBC'));

    $payerBankMbr->appendChild($doc->createElement('MmbId', $_payerInfo->PayerBIK));

    $payerBankInfo->appendChild($doc->createElement('Nm', $_payerInfo->PayerBankName));

    $payerBankPostalAddress = $doc->createElement('PstlAdr');
    $payerBankInfo->appendChild($payerBankPostalAddress);

    $payerBankPostalAddress->appendChild($doc->createElement('Ctry', 'RU'));

    $payerBankAccount = $doc->createElement('DbtrAgtAcct');
    $payments->appendChild($payerBankAccount);

    $payerBankAccountId = $doc->createElement('Id');
    $payerBankAccount->appendChild($payerBankAccountId);

    $payerBankAccountIdOther = $doc->createElement('Othr');
    $payerBankAccountId->appendChild($payerBankAccountIdOther);

    $payerBankAccountIdOther->appendChild($doc->createElement('Id', $_payerInfo->PayerBankAccount));
    
    foreach($paymentorder->PaymentOrders as $order) {
      $totalAmount += $order->Amount;
      $transaction = $doc->createElement('CdtTrfTxInf');
      $payments->appendChild($transaction);

      $paymentInfo = $doc->createElement('RmtInf');

      $paymentDefinition = $doc->createElement('Strd');

      $referenceDocument = $doc->createElement('RfrdDocInf');
      $paymentDefinition->appendChild($referenceDocument);

      $referenceDocumentPaymentType = $doc->createElement('Tp');
      $referenceDocument->appendChild($referenceDocumentPaymentType);

      $referenceDocumentPaymentTypeCd = $doc->createElement('CdOrPrtry');
      $referenceDocumentPaymentType->appendChild($referenceDocumentPaymentTypeCd);

      $referenceDocumentPaymentTypeCd->appendChild($doc->createElement('Prtry', 'POD'));

      $referenceDocument->appendChild($doc->createElement('RltdDt', $order->CreationTime->format('Y-m-d')));

      $payment = $doc->createElement('PmtId');
      $transaction->appendChild($payment);

      $payment->appendChild($doc->createElement('InstrId', $order->PaymentID));
      $payment->appendChild($doc->createElement('EndToEndId', $order->PaymentNO));

      $transactionInfo = $doc->createElement('PmtTpInf');
      $transaction->appendChild($transactionInfo);

      $serviceLevel = $doc->createElement('SvcLvl');
      $transactionInfo->appendChild($serviceLevel);

      $serviceLevel->appendChild($doc->createElement('Cd', ($order->Instant?'URGP':'NURG')));

      $amount = $doc->createElement('Amt');
      $transaction->appendChild($amount);

      $amountCcy = $doc->createElement('InstdAmt', $order->Amount);
      $amountCcy->setAttribute('Ccy', ($order->MoneyCode)?($order->MoneyCode):'RUB');
      $amount->appendChild($amountCcy);

      $chargeType = $doc->createElement('ChrgBr', 'DEBT');
      $transaction->appendChild($chargeType);

      if(isset($order->Ref)) {
        $referenceTransaction = $doc->createElement('CdtrRefInf');
        $paymentDefinition->appendChild($referenceTransaction);

        $referenceTransaction->appendChild($doc->createElement('Ref', $order->Ref));
      }

      $description = '';

      if($order->MoneyCode) {
        $regulatoryData = $doc->createElement('RgltryRptg');
        $transaction->appendChild($regulatoryData);

        $moneyType = $doc->createElement('Dtls');
        $regulatoryData->appendChild($moneyType);

        $moneyType->appendChild($doc->createElement('Tp', 'VO'));
        $moneyType->appendChild($doc->createElement('Cd', $order->MoneyCode));
        $description .= 'VO'.$order->MoneyCode.' ';
      }

      $tax = $doc->createElement('Tax');

      $taxInfo = null;

      if(($order->TaxType == BankPaymentOrder::VTIN) || ($order->TaxType == BankPaymentOrder::VTPS)) {
        $taxAmount = $doc->createElement('TaxAmt');
        $taxInfo = $doc->createElement('Rcrd');
        $tax->appendChild($taxInfo);
        $taxInfo->appendChild($taxAmount);
        $taxAmount->appendChild($doc->createElement('Rate', $order->Tax));
      }

      $description .= $order->Destination;
      if($order->TaxType == BankPaymentOrder::VTIN) {
        if(!$taxInfo) {
          $taxInfo = $doc->createElement('Rcrd');
          $tax->appendChild($taxInfo);
        }
        $description .= ', Включая НДС '.round($order->Amount*$order->Tax/100, 2);
        $taxInfo->appendChild($doc->createElement('AddtlInf', 'VTIN'));
      } elseif($order->TaxType == BankPaymentOrder::VTPS) {
        if(!$taxInfo) {
          $taxInfo = $doc->createElement('Rcrd');
          $tax->appendChild($taxInfo);
        }
        $description .= ', Не включая НДС '.round($order->Amount/(1-$order->Tax/100)-$order->Amount, 2);
        $taxInfo->appendChild($doc->createElement('AddtlInf', 'VTPS'));
      } else {
        $description .= ', Без НДС';
//        $taxInfo = $doc->createElement('Rcrd');
//        $taxInfo->appendChild($doc->createElement('AddtlInf', 'VTNA'));
      }
      $paymentInfo->appendChild($doc->createElement('Ustrd', $description));
      $paymentInfo->appendChild($paymentDefinition);

      if(!empty($order->PayerKPP)) {
        $taxDebitor = $doc->createElement('Dbtr');

        $taxDebitor->appendChild($doc->createElement('TaxTp', $order->PayerKPP));
      }

      $payingBank = $doc->createElement('CdtrAgt');
      $transaction->appendChild($payingBank);
  
      $payingBankInfo = $doc->createElement('FinInstnId');
      $payingBank->appendChild($payingBankInfo);
  
      $payingBankMbr = $doc->createElement('ClrSysMmbId');
      $payingBankInfo->appendChild($payingBankMbr);
  
      $payingBankSysId = $doc->createElement('ClrSysId');
      $payingBankMbr->appendChild($payingBankSysId);
  
      $payingBankSysId->appendChild($doc->createElement('Cd', 'RUCBC'));

      $payingBankMbr->appendChild($doc->createElement('MmbId', $order->PayingBIK));
      $payingBankInfo->appendChild($doc->createElement('Nm', $order->PayingBankName));
  
      $payingBankPostalAddress = $doc->createElement('PstlAdr');
      $payingBankInfo->appendChild($payingBankPostalAddress);
  
      $payingBankPostalAddress->appendChild($doc->createElement('Ctry', 'RU'));

      $payingBankAccount = $doc->createElement('CdtrAgtAcct');
      $transaction->appendChild($payingBankAccount);
  
      $payingBankAccountId = $doc->createElement('Id');
      $payingBankAccount->appendChild($payingBankAccountId);
  
      $payingBankAccountIdOther = $doc->createElement('Othr');
      $payingBankAccountId->appendChild($payingBankAccountIdOther);
  
      $payingBankAccountIdOther->appendChild($doc->createElement('Id', $order->PayingBankAccount));

      $paying = $doc->createElement('Cdtr');
      $transaction->appendChild($paying);

      $paying->appendChild($doc->createElement('Nm', $order->Paying));

      $payingPostalAddress = $doc->createElement('PstlAdr');
      $paying->appendChild($payingPostalAddress);
  
      $payingPostalAddress->appendChild($doc->createElement('Ctry', 'RU'));

      $payingId = $doc->createElement('Id');
      $paying->appendChild($payingId);
  
      $payingOrgId = $doc->createElement('OrgId');
      $payingId->appendChild($payingOrgId);
  
      $payingOrgIdOther = $doc->createElement('Othr');
      $payingOrgId->appendChild($payingOrgIdOther);
  
      $payingOrgIdOther->appendChild($doc->createElement('Id', $order->PayingINN));

      $payingSchemeName = $doc->createElement('SchmeNm');
      $payingOrgIdOther->appendChild($payingSchemeName);
  
      $payingSchemeNameCd = $doc->createElement('Cd', 'TXID');
      $payingSchemeName->appendChild($payingSchemeNameCd);
  
      if(!empty($order->PayingKPP)) {
        $taxCreditor = $doc->createElement('Cdtr');

        $taxCreditor->appendChild($doc->createElement('TaxTp', $order->PayingKPP));
      }

      $payingAccount = $doc->createElement('CdtrAcct');
      $transaction->appendChild($payingAccount);
  
      $payingAccountId = $doc->createElement('Id');
      $payingAccount->appendChild($payingAccountId);
  
      $payingAccountIdOther = $doc->createElement('Othr');
      $payingAccountId->appendChild($payingAccountIdOther);
  
      $payingAccountIdOther->appendChild($doc->createElement('Id', $order->PayingAccount));
  
      $payingAccountSchemeName = $doc->createElement('SchmeNm');
      $payingAccountIdOther->appendChild($payingAccountSchemeName);
  
      $payingAccountSchemeNameCd = $doc->createElement('Cd', 'BBAN');
      $payingAccountSchemeName->appendChild($payingAccountSchemeNameCd);

      $purpose = $doc->createElement('Purp');
      $transaction->appendChild($purpose);

//      $purpose->appendChild($doc->createElement('Prtry', ($order->Instant?'HIGH':'NORM')));
      $purpose->appendChild($doc->createElement('Prtry', ($order->Instant?'1':'5')));


      $transaction->appendChild($paymentInfo);

      if(!empty($order->PayingKPP)) $tax->appendChild($taxCreditor);
      if(!empty($order->PayerKPP)) $tax->appendChild($taxDebitor);

      if($order->PayerStatus) {
        if(!$taxInfo) {
          $taxInfo = $doc->createElement('Rcrd');
          $tax->appendChild($taxInfo);
        }
        $taxInfo->appendChild($doc->createElement('DbtrSts', $order->PayerStatus));
      }

      if($order->CBC) {
        if(!$taxInfo) {
          $taxInfo = $doc->createElement('Rcrd');
          $tax->appendChild($taxInfo);
        }
        $taxInfo->appendChild($doc->createElement('CtgyDtls', $order->CBC));
      }

      if($order->OCTMO) {
        $tax->appendChild($doc->createElement('AdmstnZn', $order->OCTMO));
      }

      if($order->Category) {
        if(!$taxInfo) {
          $taxInfo = $doc->createElement('Rcrd');
          $tax->appendChild($taxInfo);
        }
        $taxInfo->appendChild($doc->createElement('Ctgy', $order->Category));
      }

      if($order->TaxFrom && $order->TaxTo) {
        $taxPeriod = $doc->createElement('Prd');
        $taxInfo->appendChild($taxPeriod);

        $taxPeriod->appendChild($doc->createElement('FrDt', $order->TaxFrom->format('d.m.Y')));
        $taxPeriod->appendChild($doc->createElement('ToDt', $order->TaxTo->format('d.m.Y')));
        $taxPeriod->appendChild($doc->createElement('Yr', $order->TaxFrom->format('Y')));
        $diff = $order->TaxTo->diff($order->TaxFrom);
        if($diff->m==1) {
          $TP='МС.'.($order->TaxFrom->format('m\.Y'));
        } elseif($diff->m==3) {
          $TP='КВ.0'.((int) ($order->TaxFrom->format('m')/3)+1).'.'.($order->TaxFrom->format('Y'));
        } elseif($diff->m==6) {
          $TP='ПЛ.0'.((int) ($order->TaxFrom->format('m')/6)+1).'.'.($order->TaxFrom->format('Y'));
        } else {
          $TP='ГД.00.'.($order->TaxFrom->format('Y'));
        }
        $taxPeriod->appendChild($doc->createElement('Tp', $TP));
      }

      if($order->Customs) {
        $taxCustoms = $doc->createElement('Cdtr');
        $tax->appendChild($taxCustoms);

        $taxCustoms->appendChild($doc->createElement('RegnId', $order->Customs));
      }

      if($order->Customs || $order->TaxFrom || $order->TaxTo || $order->Category || $order->CBC || $order->OCTMO) {
        if($order->TaxDest) {
          $tax->appendChild($doc->createElement('RefNb', $order->TaxDest));
        } else {
          $tax->appendChild($doc->createElement('RefNb', $order->PaymentNo));
        }

        if($order->TaxDate) {
          $tax->appendChild($doc->createElement('Dt', $order->TaxDate->format('Y-m-d\TH:i:s')));
        } else {
          $tax->appendChild($doc->createElement('Dt', $order->CreationTime->format('Y-m-d\TH:i:s')));
        }
      }
      if($taxInfo) $transaction->insertBefore($tax, $paymentInfo);

    }

//    $header->appendChild($doc->createElement('CtrlSum', $totalAmount));

    $headerPayerInfo = $doc->createElement('InitgPty');
    $header->appendChild($headerPayerInfo);

    $headerPayerInfo->appendChild($doc->createElement('Nm', $_payerInfo->Payer));

    $headerPayerId = $doc->createElement('Id');
    $headerPayerInfo->appendChild($headerPayerId);

    $headerPayerOrgId = $doc->createElement('OrgId');
    $headerPayerId->appendChild($headerPayerOrgId);

    $headerPayerOrgIdOther = $doc->createElement('Othr');
    $headerPayerOrgId->appendChild($headerPayerOrgIdOther);

    $headerPayerOrgIdOther->appendChild($doc->createElement('Id', $_payerInfo->PayerINN));

    $headerPayerSchemeName = $doc->createElement('SchmeNm');
    $headerPayerOrgIdOther->appendChild($headerPayerSchemeName);

    $headerPayerSchemeNameCd = $doc->createElement('Prtry', '000000');
    $headerPayerSchemeName->appendChild($headerPayerSchemeNameCd);

    $signatures = $doc->createElement('SplmtryData');
    $content->appendChild($signatures);

    $envelope = $doc->createElement('Envlp');
    $signatures->appendChild($envelope);

    $signaturestring = $doc->createElement('SngtrSt');
    $envelope->appendChild($signaturestring);
    return $doc->saveXML();
  }

  /**
   * Отправляет запрос на банковскую выписку
   *
   * @param string $statement Текстовые данные выписки в формате XML
   * @return RequestResult Результат выполнения запроса
   */
  public function requestStatement(string $statement) {
    return $this->sendRequest($this->server.'/API/v1/ISO20022/Statements', 'POST', $statement);
  }

  /**
   * Получение выписки по запросу
   *
   * @param string $MessageID Уникальный номер сообщения
   * @return RequestResult Результат выполнения запроса в виде структуры данных 
   */
  public function getStatement(string $MessageID) {
    if($MessageID) {
      return $this->sendRequest($this->server.'/API/v1/ISO20022/Statements/'.$MessageID, 'GET', null);
    }
    return null;
  }

  /**
   * Отправляет запрос на банковский сервер, возвращает статус ответа сервера
   * 
   * @param string $uri Адрес узла запроса
   * @param string $method Используемый HTTP метод GET или POST
   * @param string $xmlData Данные в формате XML
   * @return RequestResult Результат выполнения запроса в виде структуры данных
   */
  private function sendRequest(string $uri, string $method, $xmlData) {
    $auth = base64_encode($this->login.':'.$this->password);
    $options = array(
      'http' => array(
        'header'  => array("Content-Type: application/xml", "Authorization: Basic $auth", "Accept: application/xml"),
        'method'  => $method,
        'content' => $xmlData,
        'timeout' => 60,
        'ignore_errors' => 1
      ),
      "ssl"=>array(
        "verify_peer"=>false,
        "verify_peer_name"=>false,
      )
    );
//    printf(print_r($options, true));
    $context  = stream_context_create($options);
    $xmlresult = file_get_contents($uri, false, $context);
    $response_code = explode(' ',$http_response_header[0])[1];
    if ($xmlresult === FALSE) {
      throw new \Exception("Ошибка отправки запроса: ".print_r($http_response_header, true));
    }
    $result = null;
    if($response_code==500) {
      file_put_contents('error.html', $xmlresult);
      $result = new \RequestResult($response_code, null);
    } else {
      $result = \RequestResult::create($response_code, $xmlresult);
    }
    return $result;
  
  }

  /**
   * Отправка платежного поручения
   *
   * @param string $po Подписанное платежное поручение в формате XML
   * @return RequestResult Результат выполнения запроса в виде структуры данных 
   */
  public function sendPaymentOrder(string $po) {
    return $this->sendRequest($this->server.'/API/v1/ISO20022/Payments', 'POST', $po);
  }

  /**
   * Получение статуса платежного поручения
   *
   * @param string $MessageID Уникальный номер сообщения
   * @param string $PaymentID Уникальный номер платежного поручения
   * @return RequestResult Результат выполнения запроса в виде структуры данных 
   */
  public function getPaymentOrderStatus(string $MessageID=null, string $PaymentId=null) {
    if($MessageID) {
      return $this->sendRequest($this->server.'/API/v1/ISO20022/Payments/'.$MessageID, 'GET', null);
    }
    if($PaymentId) {
      return $this->sendRequest($this->server.'/API/v1/ISO20022/Payments/Transactions/'.$PaymentId, 'GET', null);
    }
    return null;
  }
}

/**
 * Класс результата отправки запроса
 */
class RequestResult {

  /**
   * Сообщение обработано и исполнено
   */ 
  const Successfull = 0;
  /**
   * Сообщение получено
   */
  const Received = 1;
  /**
   * Сообщение отклонено
   */
  const Rejected = 2;
  /**
   * Сообщение принято
   */
  const Accepted = 3;
  /**
   * Сообщение принято не в полном объеме
   */
  const PartiallyAccepted = 4;


  /**
   * Нет ошибок
   */
  const NoError = 0;
  /**
   * Ошибка распаковки документа
   */
  const ExtractionError = 1;
  /**
   * Ошибка декодирования документа
   */
  const DecodeError = 2;
  /**
   * Ошибка формата XML запроса
   */
  const XMLError = 3;
  /**
   * Ошибка ключа ЭП
   */
  const KeyError = 4;
  /**
   * Ошибка доступа
   */
  const ForbiddenError = 5;
  /**
   * Ошибка в номере счета
   */
  const AccountError = 6;
  /**
   * Ошибка типа документа
   */
  const TypeError = 7;
  /**
   * Ошибка электронной подписи
   */
  const SignatureError = 8;
  /**
   * Неизвестная ошибка
   */
  const UnknownError = 9;

  /**
   * Результат выполнения HTTP запроса
   *
   * @var int $ResponseCode
   */
  public $ResponseCode;

  /**
   * Уникальный идентификатор сообщения
   *
   * @var int $MessageID
   */
  public $MessageID;

  /**
   * Дата и время приема сообщения
   *
   * @var DateTime $DateTime
   */
  public $DateTime;

  /**
   * Код SWIFT банка
   *
   * @var string $SWIFT
   */
  public $SWIFT;

  /**
   * БИК Банка
   *
   * @var string $BIK
   */
  public $BIK;

  /**
   * Статус сообщения
   *
   * @var int $MsgStatus
   */
  public $MsgStatus;

  /**
   * Статус пакета
   *
   * @var int $PkgStatus
   */
  public $PkgStatus;

  /**
   * Код причины присвоения статуса
   *
   * @var int $StatusCode
   */
  public $StatusCode;

  /**
   * Текст причины присвоения статуса
   *
   * @var string $StatusText
   */
  public $StatusText;

  /**
   * Универсальный конструктор результата, всегда возвращает наследника RequestResult
   *
   * @param integer $response_code Код HTML ответа
   * @param string $xmldata Текстовые или XML данные ответа
   * @return RequestResult Результат разбора ответа
   */
  public final static function create(int $response_code, string $xmldata) {
    if($xmldata) {
      $doc = @simplexml_load_string($xmldata);
      if($doc) {
        $ns = $doc->getDocNamespaces();
        switch($ns['']) {
          case 'urn:iso:std:iso:20022:tech:xsd:pain.002.001.06':
            return new \PaymentRequestResult($response_code, $doc);
          case 'urn:iso:std:iso:20022:tech:xsd:camt.053.001.05':
            return new \StatementRequestResult($response_code, $doc);
          case 'urn:iso:std:iso:20022:tech:xsd:auth.027.001.01':
            return new \AuthRequestResult($response_code, $doc);
          default:
            return new \RequestResult($response_code, $doc);
        }          
      } else {
        return new \RequestResult($response_code, $xmldata);
      }
    } else {
      return new \RequestResult($response_code, $xmldata);
    }
  }

  public function __construct(int $response_code, $xmldata) {
    $this->ResponseCode = $response_code;
    $this->MessageID=0;
    $this->DateTime=new \DateTime();
    $this->SWIFT='';
    $this->BIK='';
    $this->MsgStatus=self::Received;
    $this->PkgStatus=self::Received;
    $this->StatusCode=self::NoError;
    $this->StatusText='';
    if($xmldata) {
      $this->MsgStatus=self::Rejected;
      $this->PkgStatus=self::Rejected;
      $doc = null;
      if($xmldata instanceof \SimpleXMLElement) $doc = $xmldata;
      else $doc = @simplexml_load_string($xmldata);
      if(!$doc) {
        $this->StatusText = $xmldata;
      }
    }
  }

}

/**
 * Класс результата отправки запроса платежного поручения
 */
class PaymentRequestResult extends RequestResult {

  public function __construct(int $response_code, \SimpleXMLElement $doc) {
    parent::__construct($response_code, $doc);
    $this->MessageID = (string) $doc->CstmrPmtStsRpt->GrpHdr->MsgId;

    $this->DateTime = new \DateTime((string) $doc->CstmrPmtStsRpt->GrpHdr->CreDtTm);

    $this->SWIFT = (string) $doc->CstmrPmtStsRpt->GrpHdr->InitgPty->Id->OrgId->AnyBIC;

    $this->BIK = (string) $doc->CstmrPmtStsRpt->GrpHdr->InitgPty->Id->OrgId->Othr->Id;

    $StatusMessage = (string) $doc->CstmrPmtStsRpt->OrgnlGrpInfAndSts->GrpSts;
    switch($StatusMessage) {
      case 'RCVD': $this->MsgStatus = parent::Received; break;
      case 'ACSP': $this->MsgStatus = parent::Accepted; break;
      case 'PART': $this->MsgStatus = parent::PartiallyAccepted; break;
      case 'ACSC': $this->MsgStatus = parent::Successfull; break;
      default: {
        $this->MsgStatus = parent::Rejected;
      }
    }

    $StatusMessage = (string) $doc->CstmrPmtStsRpt->OrgnlPmtInfAndSts->PmtInfSts;
    switch($StatusMessage) {
      case 'RCVD': $this->PkgStatus = parent::Received; break;
      case 'ACSP': $this->PkgStatus = parent::Accepted; break;
      case 'PART': $this->PkgStatus = parent::PartiallyAccepted; break;
      case 'ACSC': $this->PkgStatus = parent::Successfull; break;
      default: {
        $this->PkgStatus = parent::Rejected;
      }
    }

    $StatusMessage = '';
    if(isset($doc->CstmrPmtStsRpt->OrgnlPmtInfAndSts->TxInfAndSts->StsRsnInf)) $StatusMessage = (string) $doc->CstmrPmtStsRpt->OrgnlPmtInfAndSts->TxInfAndSts->StsRsnInf->Rsn->Cd;
    switch($StatusMessage) {
      case 'DS08': $this->StatusCode = parent::ExtractionError; break;
      case 'DS09': $this->StatusCode = parent::DecodeError; break;
      case 'TD03': $this->StatusCode = parent::XMLError; break;
      case 'DS0D': $this->StatusCode = parent::KeyError; break;
      case 'DS0H': $this->StatusCode = parent::AccountError; break;
      case 'DS0G': $this->StatusCode = parent::TypeError; break;
      case 'DS17': $this->StatusCode = parent::SignatureError; break;
      case 'DS19': $this->StatusCode = parent::ForbiddenError; break;
      case '': $this->StatusCode = parent::NoError; break;
      default: {
        $this->StatusCode = parent::UnknownError;
      }
    }

    $StatusMessage = '';
    if(isset($doc->CstmrPmtStsRpt->OrgnlPmtInfAndSts->TxInfAndSts->StsRsnInf->AddtlInf)) $StatusMessage = (string) $doc->CstmrPmtStsRpt->OrgnlPmtInfAndSts->TxInfAndSts->StsRsnInf->AddtlInf;
    $this->StatusText = $StatusMessage;
  }

}

/**
 * Класс результата отправки запроса валютного контроля
 */
class AuthRequestResult extends RequestResult {

  public function __construct(int $response_code, \SimpleXMLElement $doc) {
    parent::__construct($response_code, $doc);

    $this->MessageID = (string) $doc->CcyCtrlStsAdvc->GrpHdr->MsgId;

    $this->DateTime = new \DateTime((string) $doc->CcyCtrlStsAdvc->GrpHdr->CreDtTm);

    $this->SWIFT = (string) $doc->CcyCtrlStsAdvc->GrpHdr->RegnAgt->FinInstnId->BICFI;

    $this->BIK = (string) $doc->CcyCtrlStsAdvc->GrpHdr->RegnAgt->FinInstnId->ClrSysMmbId->MmbId;

    $StatusMessage = (string) $doc->CcyCtrlStsAdvc->GrpSts->Sts;
    switch($StatusMessage) {
      case 'RCVD': $this->MsgStatus = parent::Received; break;
      case 'ACSP': $this->MsgStatus = parent::Accepted; break;
      case 'PART': $this->MsgStatus = parent::PartiallyAccepted; break;
      case 'ACSC': $this->MsgStatus = parent::Successfull; break;
      default: {
        $this->MsgStatus = parent::Rejected;
      }
    }

    $StatusMessage = (string) $doc->CcyCtrlStsAdvc->PkgSts->Sts;
    switch($StatusMessage) {
      case 'RCVD': $this->PkgStatus = parent::Received; break;
      case 'ACSP': $this->PkgStatus = parent::Accepted; break;
      case 'PART': $this->PkgStatus = parent::PartiallyAccepted; break;
      case 'ACSC': $this->PkgStatus = parent::Successfull; break;
      default: {
        $this->PkgStatus = parent::Rejected;
      }
    }

    $StatusMessage = '';
    if(isset($doc->CcyCtrlStsAdvc->PkgSts->StsRsn)) $StatusMessage = (string) $doc->CcyCtrlStsAdvc->PkgSts->StsRsn->Rsn->Cd;
    switch($StatusMessage) {
      case 'DS08': $this->StatusCode = parent::ExtractionError; break;
      case 'DS09': $this->StatusCode = parent::DecodeError; break;
      case 'TD03': $this->StatusCode = parent::XMLError; break;
      case 'DS0D': $this->StatusCode = parent::KeyError; break;
      case 'DS0H': $this->StatusCode = parent::AccountError; break;
      case 'DS0G': $this->StatusCode = parent::TypeError; break;
      case 'DS17': $this->StatusCode = parent::SignatureError; break;
      case 'DS19': $this->StatusCode = parent::ForbiddenError; break;
      case '': $this->StatusCode = parent::NoError; break;
      default: {
        $this->StatusCode = parent::UnknownError;
      }
    }

    $StatusMessage = '';
    if(isset($doc->CcyCtrlStsAdvc->PkgSts->StsRsn)) $StatusMessage = (string) $doc->CcyCtrlStsAdvc->PkgSts->StsRsn->AddtlInf;
    $this->StatusText = $StatusMessage;
  }

}

/**
 * Класс результата отправки запроса выписки
 */
class StatementRequestResult extends RequestResult {

  /**
   * Платежные поручения в виде массива экземпляров BankPaymentOrder
   *
   * @var BankPaymentOrder $Payments[]
   */
  public $Payments;

  /**
   * Баланс в валюте счета
   *
   * @var double $Balance
   */
  public $Balance;

  public function __construct(int $response_code, \SimpleXMLElement $doc) {
    parent::__construct($response_code, $doc);
    $this->MessageID = (string) $doc->BkToCstmrStmt->GrpHdr->MsgId;

    $this->DateTime = new \DateTime((string) $doc->BkToCstmrStmt->GrpHdr->MsgIdCreDtTm);

    $this->SWIFT = (string) $doc->BkToCstmrStmt->Stmt->Acct->Svcr->FinInstnId->BICFI;

    $this->BIK = (string) $doc->BkToCstmrStmt->Stmt->Acct->Svcr->FinInstnId->ClrSysMmbId->MmbId;

    $this->MsgStatus = parent::Successfull;
    $this->PkgStatus = parent::Successfull;
    $this->StatusCode = parent::NoError;

    $this->Balance = (string) $doc->BkToCstmrStmt->Bal->Amt;

    $this->Payments = array();

    foreach($doc->BkToCstmrStmt->Stmt->Ntry as $entry) {
      $payment = new \BankPaymentOrder();
      $payment->CreationTime = new \DateTime((string) $entry->BookgDt->Dt);
      $payment->Amount = (string) $entry->Amt;
      $payment->Amount *= (((string) $entry->CdtDbtInd)=='DBIT')?1:-1;
      $payment->MoneyCode = (string) $payment->Amount['@Ccy'];
      $payment->Status = (((string) $entry->Sts)=='BOOK')?BankPaymentOrder::StatusSuccess:BankPaymentOrder::StatusPending;

      $details = $entry->NtryDtls->TxDtls;
      $payment->PaymentNO = (string) $details->Refs->EndToEndId;
      if(isset($details->RmtInf->Strd[0])) {
        $payment->Ref = (string) $details->RmtInf->Strd[0]->CdtrRefInf->Ref;
      }
      $payment->Instant = in_array((string) $details->Purp->Prtry, array('HIGH', '1', '2', '3')); 
      $payment->Destination = (string) $details->RmtInf->Ustrd;
      if(isset($details->RmtInf->Strd[0]->AddtlRmtInf)) $payment->Destination = (string) $details->RmtInf->Strd[0]->AddtlRmtInf;

      $payment->Payer = (string) $details->RltdPties->Dbtr->Nm;
      if(isset($details->RltdPties->Dbtr->PstlAdr->AdrLine)) $payment->Payer = (string) $details->RltdPties->Dbtr->PstlAdr->AdrLine;
      $payment->PayerINN = (string) $details->RltdPties->Dbtr->Id->OrgId->Othr->Id;
      $payment->PayerAccount = (string) $details->RltdPties->DbtrAcct->Id->Othr->Id;
      $payment->PayerBankAccount = (string) $details->RltdAgts->DbtrAgt->FinInstnId->Othr->Id;
      $payment->PayerBankName = (string) $details->RltdAgts->DbtrAgt->FinInstnId->Nm;
      if(isset($details->RltdAgts->DbtrAgt->FinInstnId->PstlAdr->AdrLine)) $payment->PayerBankName = $details->RltdAgts->DbtrAgt->FinInstnId->PstlAdr->AdrLine;

      $payment->Paying = (string) $details->RltdPties->Cdtr->Nm;
      if(isset($details->RltdPties->Cdtr->PstlAdr->AdrLine)) $payment->Paying = (string) $details->RltdPties->Cdtr->PstlAdr->AdrLine;
      $payment->PayingINN = (string) $details->RltdPties->Cdtr->Id->OrgId->Othr->Id;
      $payment->PayerAccount = (string) $details->RltdPties->CdtrAcct->Id->Othr->Id;
      if(isset($details->RltdAgts->CdtrAcct->FinInstnId->Othr->Id)) $payment->PayingBankAccount = (string) $details->RltdAgts->CdtrAcct->FinInstnId->Othr->Id;
      $payment->PayingBankName = (string) $details->RltdAgts->CdtrAgt->FinInstnId->Nm;
      if(isset($details->RltdAgts->CdtrAgt->FinInstnId->PstlAdr->AdrLine)) $payment->PayingBankName = (string) $details->RltdAgts->CdtrAgt->FinInstnId->PstlAdr->AdrLine;
      //TODO: Расшифровка налоговых платежей
      $this->Payments[] = $payment;
    }
  }

}

/**
 * Класс пакета платежных поручений
 */
class BankPaymentOrderPackage {
  /**
   * Дата создания пакета ПП
   *
   * @var \DateTime $CreationTime
   */
  public $CreationTime;
  /**
   * Идентификатор сообщения
   *
   * @var integer $MessageID
   */
  public $MessageID;
  /**
   * Идентификатор пакета платежных поручений
   *
   * @var integer $PacketID
   */
  public $PacketID;
  /**
   * Платежные получения 
   *
   * @var BankPaymentOrder $PaymentOrders[]
   */
  public $PaymentOrders;
  /**
   * Метод платежа, по умолчанию TRF
   *
   * @var string $PaymentMethod
   */
  public $PaymentMethod;

  function __construct() {
    $this->CreationTime = new \DateTime();
    $this->MessageID = $this->CreationTime->getTimestamp()-1;
    $this->PacketID = $this->CreationTime->getTimestamp();
    $this->PaymentOrders = array();
    $this->PaymentMethod = 'TRF';
  }
}

/**
 * Класс платежного поручения
 */
class BankPaymentOrder {
  /**
   * Без НДС
   */
  const VTNA = 0;
  /**
   * НДС в сумме
   */
  const VTIN = 1;
  /**
   * НДС сверху
   */
  const VTPS = 2;

  /**
   * Дата документа
   *
   * @var \DateTime $CreationTime
   */
  public $CreationTime;
  /**
   * Идентификатор ПП (по умолчанию метка времени UNIX)
   *
   * @var string $PaymentID
   */
  public $PaymentID;
  /**
   * Номер ПП
   *
   * @var string $PaymentNO
   */
  public $PaymentNO;
  /**
   * Приоритетный платеж
   *
   * @var boolean $Instant
   */
  public $Instant;
  /**
   * Сумма
   *
   * @var double $Amount
   */
  public $Amount;
  /**
   * Код платежа
   *
   * @var integer $Ref
   */
  public $Ref;
  /**
   * Назначение платежа
   *
   * @var string $Destination
   */
  public $Destination;
  /**
   * Код валюты платежа
   *
   * @var integer $MoneyCode
   */
  public $MoneyCode;
  /**
   * Размер НДС в процентах
   *
   * @var integer $Tax
   */
  public $Tax;
  /**
   * Тип НДС документа
   *
   * @var integer $TaxType
   */
  public $TaxType;
  /**
   * Наименование плательщика
   *
   * @var string $Payer
   */
  public $Payer;
  /**
   * ИНН Плательщика
   *
   * @var string $PayerINN
   */
  public $PayerINN;
  /**
   * КПП Плательщика
   *
   * @var string $PayerKPP
   */
  public $PayerKPP;
  /**
   * Расчетный счет плательщика
   *
   * @var string $PayerAccount
   */
  public $PayerAccount;
  /**
   * БИК Банка плательщика
   *
   * @var string $PayerBIK
   */
  public $PayerBIK;
  /**
   * Наименование банка плательщика
   *
   * @var string $PayerBankName
   */
  public $PayerBankName;
  /**
   * Корр. счет банка плательщика
   *
   * @var string $PayerBankAccount
   */
  public $PayerBankAccount;
  
  /**
   * Наименование получателя
   *
   * @var string $Paying
   */
  public $Paying;
  /**
   * ИНН Получателя
   *
   * @var string $PayingINN
   */
  public $PayingINN;
  /**
   * КПП Получателя
   *
   * @var string $PayingKPP
   */
  public $PayingKPP;
  /**
   * Расчетный счет получателя
   *
   * @var string $PayingAccount
   */
  public $PayingAccount;
  /**
   * БИК Банка получателя
   *
   * @var string $PayingBIK
   */
  public $PayingBIK;
  /**
   * Наименование банка получателя
   *
   * @var string $PayingBankName
   */
  public $PayingBankName;
  /**
   * Корр. счет банка получателя
   *
   * @var string $PayingBankAccount
   */
  public $PayingBankAccount;
  
  //Только бюджет
  /**
   * Статус плательщика
   *
   * @var integer $PayerStatus
   */
  public $PayerStatus;
  /**
   * КБК
   *
   * @var integer $CBC
   */
  public $CBC;
  /**
   * ОКТМО
   *
   * @var integer $OCTMO
   */
  public $OCTMO;
  /**
   * Код основания платежа
   *
   * @var integer $Category
   */
  public $Category;
  /**
   * Код таможенного органа
   *
   * @var integer $Customs
   */
  public $Customs;
  /**
   * Начало налогового периода
   *
   * @var \DateTime $TaxFrom
   */
  public $TaxFrom;
  /**
   * Конец налогового периода
   *
   * @var \DateTime $TaxTo
   */
  public $TaxTo;
  /**
   * Номер налогового документа
   *
   * @var string $TaxDest
   */
  public $TaxDest;
  /**
   * Дата налогового документа
   *
   * @var \DateTime $TaxDate
   */
  public $TaxDate;

  /**
   * Успешно проведено
   */
  const StatusSuccess = 0;
  /**
   * Ожидает проведения
   */
  const StatusPending = 1;
  /**
   * Подготовлено
   */
  const StatusPrepared = 2;
  /**
   * Статус платежного поручения
   * 
   * @var int $Status
   */
  public $Status;

  public function __construct() {
    $this->CreationTime = new \DateTime();
    $this->PaymentID = (string) ($this->CreationTime->getTimestamp()+1);
    $this->PaymentNO = substr($this->PaymentID, -6);
    $this->Instant = false;
    $this->Amount = 0;
    $this->Ref = null;
    $this->Destination = '';
    $this->MoneyCode = null;
    $this->Tax = 20;
    $this->TaxType = self::VTIN;
    $this->Payer = '';
    $this->PayerINN = '';
    $this->PayerKPP = '';
    $this->PayerAccount = '';
    $this->PayerBIK = '';
    $this->PayerBankName = '';
    $this->PayerBankAccount = '';
    $this->Paying = '';
    $this->PayingINN = '';
    $this->PayingKPP = '';
    $this->PayingAccount = '';
    $this->PayingBIK = '';
    $this->PayingBankName = '';
    $this->PayingBankAccount = '';
    //Только бюджет
    $this->PayerStatus = null;
    $this->CBC = null;
    $this->OCTMO = null;
    $this->Category = null;
    $this->Customs = null;
    $this->TaxFrom = null;
    $this->TaxTo = null;
    $this->TaxDest = null;
    $this->TaxDate = null;
    $this->Status = self::StatusPrepared;
  }
}

/**
 * Класс запроса банковской выписки
 */
class BankStatementRequest {
  /**
   * Дата документа
   *
   * @var \DateTime $CreationTime
   */
  public $CreationTime;
  /**
   * Идентификатор Сообщения (по умолчанию метка времени UNIX)
   *
   * @var string $MessageID
   */
  public $MessageID;

  /**
   * Идентификатор пакета выписки
   *
   * @var string $PacketID
   */
  public $PacketID;

  /**
   * Признак получения данных по типу "Выписка"
   */
  const StatementReqConstant = 'HMQSTASCF';

  /**
   * Номер банковского счета
   *
   * @var string $Account
   */
  public $Account;

  /**
   * Дата-Время начала периода
   *
   * @var \DateTime $DateFrom
   */
  public $DateFrom;

  /**
   * Дата-Время окончания периода
   *
   * @var \DateTime $DateTo
   */
  public $DateTo;

  /**
   * Признак "Показать все операции"
   */
  const StatementAllConstant = 'ALLL';

  /**
   * Наименование организации
   *
   * @var string $Org
   */
  public $Org;

  /**
   * Создает запрос на выписку, по умолчанию дата и время запроса установлены на интервал двух полных последних суток.
   */
  function __construct() {
    $this->CreationTime = new \DateTime();
    $this->MessageID = $this->CreationTime->getTimestamp()-1;
    $this->PacketID = $this->CreationTime->getTimestamp();
    $this->Org='';
    $this->Account='';
    $this->DateFrom = new \DateTime();
    $this->DateFrom->sub(new \DateInterval('P1D'));
    $this->DateFrom->setTime(0, 0, 0, 0);
    $this->DateTo = new \DateTime();
    $this->DateTo->add(new \DateInterval('P1D'));
    $this->DateTo->setTime(0, 0, 0, 0);
  }
 
}

/**
 * XMLDSig автолоадер для экземпляров XMLDSig пространства имен
 *
 * @param string $className Указывает имя загружаемого класса
 * @return void
 */
function xmldsig_autoload(string $className) {
  $classPath = explode('\\', $className);
  if(('Selective' == $classPath[0]) && ('XmlDSig' == $classPath[1])) {
    array_shift($classPath);
    array_shift($classPath);
    require_once __DIR__.'/xmldsig/'.implode('/', $classPath).'.php';
  }
}

/**
 * Регистрируем автолоадер для поиска XMLDSig классов
 */
spl_autoload_register('xmldsig_autoload');

?>