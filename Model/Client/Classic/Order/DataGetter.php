<?php
namespace Dfe\Alignet\Model\Client\Classic\Order;
use Dfe\Alignet\Cfg;
use Dfe\Alignet\Model\Order\ExtOrderId as EOI;
use Dfe\Alignet\Model\Session as S;
use Magento\Framework\Stdlib\DateTime\DateTime as DT;
use Magento\Sales\Model\Order as O;
# 2020-12-09
final class DataGetter {
	/** @var EOI */
	protected $extOrderIdHelper;

	/** @var DT */
	protected $dateTime;

	/** @var S */
	protected $session;

	# 2026-12-27 "Refactor PayMe response controller and PHP 7.1-compatible test for 4.0.6": https://github.com/mage2pro/alignet/issues/28
	/** @var string|null */
	protected $acquirerId;

	/** @var string|null */
	protected $idEntCommerce;

	/** @var string|null */
	protected $keywallet;

	/** @var string|null */
	protected $idCommerce;

	/** @var string|null */
	protected $key;

	/** @var string|null */
	protected $modalVPOS2;

	/** @var string|null */
	protected $tipoModal;

	/** @var string|null */
	protected $currency_iso;

	/**
	 * 2020-12-09
	 * 2026-12-27 "Refactor PayMe response controller and PHP 7.1-compatible test for 4.0.6": https://github.com/mage2pro/alignet/issues/28
	 */
	function __construct(EOI $extOrderIdHelper, DT $dateTime, S $session) {
		$this->extOrderIdHelper = $extOrderIdHelper;
		$this->dateTime = $dateTime;
		$this->session = $session;
	}

	/**
	 * @used-by \Dfe\Alignet\Model\Client\Classic\Order::getDataForOrderCreate()
	 * @return array(string => mixed)
	 */
	function getBasicData(O $order) {
		$oid =(int)$order->getId(); /** @var int $oid */
		$ba = $order->getBillingAddress();
		$sa = $order->getShippingAddress();
		$c = dfe_alignet_cfg(); /** @var Cfg $c */
		if ($order->getOrderCurrencyCode() == 'USD') {
			$this->idEntCommerce = $c->getConfig('idEntCommerce_usd');
			$this->keywallet = $c->getConfig('keywallet_usd');
			$this->acquirerId = $c->getConfig('acquirerId_usd');
			$this->idCommerce = $c->getConfig('idCommerce_usd');
			$this->key = $c->getConfig('key_usd');
		}
		else {
			$this->idEntCommerce = $c->getConfig('idEntCommerce');
			$this->keywallet = $c->getConfig('keywallet');
			$this->acquirerId = $c->getConfig('acquirerId');
			$this->idCommerce = $c->getConfig('idCommerce');
			$this->key = $c->getConfig('key');
		}
		$this->currency_iso = $this->setCurrencyIso($order->getOrderCurrencyCode());
		$amt = str_replace('.','',number_format($order->getGrandTotal(),2,'.',''));
		# 2025-10-23 https://docs.alignet.com/redirect/working-version/parametros-de-envio-y-respuesta
		return [
			'acquirerId' => $this->acquirerId
			,'billingAddress' => $ba['street']
			,'billingCity' => $ba['city']
			,'billingCountry' => $order->getBillingAddress()->getCountryId() ? : '-'
			,'billingEmail' => $ba['email']
			,'billingFirstName' => $ba['firstname']
			,'billingLastName' => $ba['lastname']
			,'billingPhone' => $ba['telephone']
			,'billingState' => $ba['region'] ?: '-'
			,'billingZIP' => $ba['postcode']
			,'descriptionProducts' => 'Productos varios'
			,'idCommerce' =>  $this->idCommerce
			,'language' => 'ES'
			,'programmingLanguage' => 'ALG-MG-v3.0.3'
			,'purchaseAmount' =>  $amt
			,'purchaseCurrencyCode' =>  $this->currency_iso
			,'purchaseOperationNumber' => $oid
			,'purchaseVerification' => $this->purchaseVerification($oid, $amt, $this->currency_iso)
			,'reserved1' => "Order # {$order->getIncrementId()}" # 2025-10-23
			,'reserved2' => ''
			,'reserved3' => ''
			,'reserved4' => ''
			,'reserved5' => ''
			,'reserved6' => ''
			,'reserved7' => ''
			,'reserved8' => ''
			,'reserved9' => ''
			,'shippingAddress' => $sa['street']
			,'shippingCity' => $sa['city']
			,'shippingCountry' => $order->getShippingAddress()->getCountryId() ?: '-'
			,'shippingEmail' => $sa['email']
			,'shippingFirstName' => $sa['firstname']
			,'shippingLastName' => $sa['lastname']
			,'shippingPhone' =>$sa['telephone']
			,'shippingState' => $sa['region'] ?: '-'
			,'shippingZIP' => $ba['postcode']
			,'userCodePayme' => $this->userCodePayme([
				'billingEmail' => $ba['email']
				,'billingFirstName' => $sa['firstname']
				,'billingLastName'=> $sa['lastname']
				,'currency' => $this->currency_iso
				,'reserved1'=> ''
				,'reserved2'=> ''
				,'reserved3'=> ''
				,'userCommerce' =>(string)$order->getCustomerId()
			])
			,'userCommerce' =>  (string)$order->getCustomerId()
		];
	}

	function setCurrencyIso($code){
		$iso_code = '' ;
		switch ($code) {
			case 'USD':
				$iso_code = '840';
				break;
			case 'PEN':
				$iso_code = '604';
				break;
			 case 'BOB':
				$iso_code = '068';
				break;
			 case 'CRC':
				$iso_code = '188';
				break;
			default:
				$iso_code = '840';
				break;
		}

		return $iso_code;
	}

	/**
	 * @used-by self::getBasicData()
	 */
	function purchaseVerification($purchOperNum, $purchAmo, $purchCurrCod, $authRes = null) {
		$concatPurchase = $this->acquirerId.$this->idCommerce.$purchOperNum.$purchAmo.$purchCurrCod.$authRes.$this->key;
		return (phpversion() >= 5.3) ? openssl_digest($concatPurchase, 'sha512') : hash('sha512', $concatPurchase);
	}

	/**
	 * @return string
	 */
	function getClientIp()
	{
		return $_SERVER['REMOTE_ADDR'];
	}

	/**
	 * @return int
	 */
	function getTs()
	{
		return $this->dateTime->timestamp();
	}

	/**
	 * @param array $data
	 * @return string
	 */
	function getSigForOrderRetrieve(array $data = []) {return md5(dfe_alignet_cfg()->getConfig('keywallet'));}

	/**
	 * @used-by self::getBasicData()
	 * @param array(string => mixed) $d
	 * @return string
	 * @throws \SoapFault
	 */
	private function userCodePayme(array $d) {
		$r = ''; /** @var string $r */
		if ($customerId = dfa($d, 'userCommerce')) { /** @var int|null $customerId */
			$row = df_fetch_one('payme_usercode', '*', ['user_code' => $customerId, 'currency' => $this->currency_iso]);
			if (!($r = dfa($row, 'userCodePayme'))
				# 2021-05-13
				# The line below can throw the error:
				# «Couldn't load from 'https://www.pay-me.pe/WALLETWS/services/WalletCommerce?wsdl'»
				# https://github.com/innomuebles/m2/issues/17#issuecomment-840054608
				&& ($s = df_try(function() {return new \SoapClient(dfe_alignet_cfg()->urlWalletWSDL());}))
			) {/** @var \SoapClient $s */
				try {
					$res = $s->RegisterCardHolder([
						'idEntCommerce' => (string)$this->idEntCommerce,
						'codCardHolderCommerce' => (string)$customerId,
						'names' => $d['billingFirstName'],
						'lastNames' => $d['billingLastName'],
						'mail' => $d['billingEmail'] ,
						'reserved1' => $d['reserved1'],
						'reserved2' => $d['reserved2'],
						'reserved3' => $d['reserved3'],
						'registerVerification'=> openssl_digest(df_cc(
							$this->idEntCommerce, $customerId, $d['billingEmail'], $this->keywallet
						), 'sha512')
					]); /** @var object $res */
					$r = dfo($res, 'codAsoCardHolderWallet');
				}
				catch (\Exception $e) {df_log_e($e, $this);}
				if ($r) {
					$t = df_table('payme_usercode'); /** @var string $t */
					$p = ['userCodePayme' => $r]; /** @var array(string => mixed) $p */
					$row
						? df_conn()->update($t, $p, ['? = user_code' => $customerId, '? = currency' => $this->currency_iso])
						: df_conn()->insert($t, $p + ['currency' => $this->currency_iso, 'user_code' => $customerId])
					;
				}
			}
		}
		return $r;
	}
}