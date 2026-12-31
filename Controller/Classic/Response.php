<?php
namespace Dfe\Alignet\Controller\Classic;
use Dfe\Alignet\Model\Session as S;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\Context as Ctx;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http as RequestHttp;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface as IReq;
use Magento\Framework\DB\Adapter\AdapterInterface as IAdapter;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\View\Result\PageFactory as PF;
use Magento\Payment\Model\MethodInterface as IM;
use Magento\Sales\Api\OrderRepositoryInterface as IOR;
use Magento\Sales\Model\Order as O;
use Magento\Sales\Model\Order\Payment as OP;
use Magento\Sales\Model\OrderFactory as OF;
use Throwable as Th;
# 2020-12-09, 2025-09-23 Dmitrii Fediuk https://github.com/dmitrii-fediuk
# "Refactor the `Alignet_Paymecheckout` module": https://github.com/innomuebles/m2/issues/10
/** @final Unable to use the PHP «final» keyword here because of the M2 code generation. */
class Response extends \Magento\Framework\App\Action\Action implements CsrfAwareActionInterface {
	/** @var S */
	protected $session;

	/** @var PF */
	protected $resultPageFactory;

	/** @var OF */
	protected $_orderFactory;

	# 2026-12-26 "Fix PHP 8.3 compatibility and PayMe response handling for 4.0.5": https://github.com/mage2pro/alignet/issues/27
	/** @var IOR */
	protected $orderRepository;

	/**
	 * 2020-12-09
	 * 2026-12-27 "Refactor PayMe response controller and PHP 7.1-compatible test for 4.0.6": https://github.com/mage2pro/alignet/issues/28
	 * @used-by \Dfe\Alignet\Test\CaseT\Response::t01()
	 * @used-by \Dfe\Alignet\Test\CaseT\Response::t02()
	 */
	function __construct(Ctx $context, S $session, PF $resultPageFactory, OF $orderFactory, IOR $orderRepository) {
		parent::__construct($context);
		$this->session = $session;
		$this->resultPageFactory = $resultPageFactory;
		$this->_orderFactory = $orderFactory;
		$this->orderRepository = $orderRepository;
	}

	/**
	 * 2020-12-09
	 * 2026-12-31
	 * "Clean up Alignet Response controller and test to mage2pro conventions":
	 * https://github.com/mage2pro/alignet/issues/30
	 * @override
	 * @see \Magento\Framework\App\ActionInterface::execute()
	 * @used-by \Magento\Framework\App\Action\Action::dispatch()
	 */
	function execute() {
		try {
			# 2026-12-31
			# "Clean up Alignet Response controller and test to mage2pro conventions":
			# https://github.com/mage2pro/alignet/issues/30
			$req = $this->getRequest(); /** @var RequestHttp $req */
			$res = $req->getPostValue(); /** @var array(string => mixed) $res */
			df_log_l($this, $res, dfa($res, 'purchaseOperationNumber'));
			# 2026-12-27 "Refactor PayMe response controller and PHP 7.1-compatible test for 4.0.6": https://github.com/mage2pro/alignet/issues/28
			$raw = $res; /** @var array(string => mixed) $raw */
			# 2026-12-31
			# "Clean up Alignet Response controller and test to mage2pro conventions":
			# https://github.com/mage2pro/alignet/issues/30
			$this->session->__call('setPostdata', [$res]);
			$authorizationResult = self::field($res, 'authorizationResult'); /** @var string $authorizationResult */
			$res['purchaseOperationNumber'] = str_pad((string)dfa($res, 'purchaseOperationNumber', ''), 8, '0', STR_PAD_LEFT);
			foreach (['brand', 'cuota', 'fechaHora', 'montoAproxCuota', 'numeroCip', 'paymentReferenceCode', 'paymethod', 'plan', 'purchaseVerification', 'resultadoOperacion'] as $k) { /** @var string $k */
				$res[$k] = self::field($res, $k);
			}
			$orderId = (int)substr($res['purchaseOperationNumber'], 4, 6); /** @var int $orderId */
			if ($orderId && !$this->_orderFactory->create()->load($orderId)->getId()) {
				df_log_l($this, ['error' => 'pedido inexistente', 'orderId' => $orderId], 'missing-order');
				$this->messageManager->addErrorMessage('Tu pago no se completó y no se hizo ningún cobro. Podés intentar con otra tarjeta o escribirnos al WhatsApp 2224-2028.');
				$this->_redirect('checkout/cart');
			}
			else {
				# 2026-12-31
				# "Clean up Alignet Response controller and test to mage2pro conventions":
				# https://github.com/mage2pro/alignet/issues/30
				if (!$orderId) {
					df_error(dfa($res, 'answerMessage'));
				}
				$o = df_order($orderId); /** @var O $o */
				$isoCode = (string)dfa($res, 'purchaseCurrencyCode', ''); /** @var string $isoCode */
				$res['purchaseCurrencyCode'] = dfa(['068' => ' BS ', '188' => 'CRC ', '604' => 'S/ ', '840' => 'USD '], $isoCode, 'USD');
				$res['orden'] = $orderId;
				try {
					$usd = '840' === (string)dfa($raw, 'purchaseCurrencyCode'); /** @var bool $usd */
					$pfx = $usd ? 'payment/payme_gateway/pos_parameters_dolares/' : 'payment/payme_gateway/pos_parameters_soles/'; /** @var string $pfx */
					$sfx = $usd ? '_dls' : ''; /** @var string $sfx */
					$pvRecv = strtolower(trim((string)dfa($raw, 'purchaseVerification', ''))); /** @var string $pvRecv */
					$pvCalc = hash('sha512',
						df_cfg($pfx . 'payme_adquir_id' . $sfx) . df_cfg($pfx . 'payme_comerce_id' . $sfx)
						. dfa($raw, 'purchaseOperationNumber') . dfa($raw, 'purchaseAmount') . dfa($raw, 'purchaseCurrencyCode')
						. dfa($raw, 'authorizationResult') . df_cfg($pfx . 'payme_vpos_id' . $sfx)
					); /** @var string $pvCalc */
					if (df_nes($pvRecv)) {
						df_log_l($this, ['ar' => $authorizationResult, 'firma' => 'vacia', 'orderId' => $orderId], 'signature');
					}
					elseif (!hash_equals($pvCalc, $pvRecv)) {
						df_log_l($this, ['ar' => $authorizationResult, 'firma' => 'NO coincide', 'orderId' => $orderId], 'signature');
						$o->addStatusToHistory($o->getStatus(), 'ATENCIÓN: la firma purchaseVerification de la respuesta PayMe NO coincide (solo registro, no se rechazó).');
						$o->save();
					}
				}
				catch (Th $sigE) {df_log($sigE);}
				$this->logPayme($res, $orderId);
				$errCod = self::field($res, 'errorCode'); /** @var string $errCod */
				$errMsg = self::field($res, 'errorMessage'); /** @var string $errMsg */
				if ('00' === $authorizationResult) {
					$op = dfp($o); /** @var OP $op */
					dfp_action($op, IM::ACTION_AUTHORIZE_CAPTURE);
					$o->save();
					if (!df_my_local()) {
						dfp_mail($o);
					}
					$res = [
						'msgFecha' => "Este pedido fue generado el {$res['txDateTime']}, en breve recibirá un correo a {$res['shippingEmail']} con la confirmación del pago el cual debe imprimir y/o guardar"
						,'msgNumeroOP' => 'Su transacción con número de pedido ' . $res['purchaseOperationNumber'] . ' fue autorizada con éxito.'
						,'responseMSG' => 'Transacción Autorizada'
						,'titleColor' => 'success'
					] + $res;
				}
				elseif ('01' === $authorizationResult) {
					$res['msgNumeroOP'] = 'Su transacción con número de pedido ' . $res['purchaseOperationNumber'] . ' fue Denegada.  Tener presente que esta operación NO HA GENERADO NINGUN COBRO en su tarjeta.';
					$res['responseMSG'] = 'Transacción Denegada';
					$res['titleColor'] = 'danger';
					$o->setState(O::STATE_CANCELED)->save();
					$o->setStatus(O::STATE_CANCELED)->save();
					$o->addStatusToHistory($o->getStatus(), "Pago DENEGADO por el banco (resultado 01). Código $errCod: $errMsg");
					$o->save();
				}
				elseif ('05' === $authorizationResult) {
					$res['msgFecha'] = '-';
					$res['answerMessage'] = 'Transacción Cancelada';
					$res['msgNumeroOP'] = 'Su transacción con número de pedido ' . $res['purchaseOperationNumber'] . ' fue Cancelada. Tener presente que esta operación NO HA GENERADO NINGUN COBRO en su tarjeta.';
					$res['responseMSG'] = 'Transacción Cancelada';
					$res['titleColor'] = 'danger';
					$o->setState(O::STATE_CANCELED)->save();
					$o->setStatus(O::STATE_CANCELED)->save();
					$o->addStatusToHistory($o->getStatus(), "Pago CANCELADO o rechazado en PayMe (resultado 05). Código $errCod: $errMsg");
					$o->save();
				}
				elseif ('03' === $authorizationResult) {
					$brand = $res['brand']; /** @var string|int $brand */
					$res['brand'] = in_array($brand, [6, 25, '6', '25'], true)
						? 'PAGO EFECTIVO'
						: (in_array($brand, [7, 34, '7', '34'], true) ? 'SAFETYPAY' : '-')
					;
					$res['msgFecha'] = '-';
					$res['answerMessage'] = 'Transacción Pendiente';
					$res['msgNumeroOP'] = 'Su transacción ' . $res['purchaseOperationNumber'] . ' se encuentra pendiente de pago. Por favor acérquese a la agencia bancaria más cercana para realizar el pago con el siguiente código: <p class="pagoefectivo-cip">CIP: <b> ' . $res['numeroCip'] . '</b></p>';
					$res['responseMSG'] = 'Transacción Pendiente';
					$res['titleColor'] = 'success';
					$o->setState(O::STATE_PENDING_PAYMENT)->save();
					$o->setStatus(O::STATE_PENDING_PAYMENT)->save();
					$o->addStatusToHistory($o->getStatus(), "Pago PENDIENTE (resultado 03, CIP {$res['numeroCip']}).");
					$o->save();
				}
				else {
					$res['msgFecha'] = '-';
					$res['responseMSG'] = 'Incompleta';
					$res['titleColor'] = 'danger';
					$res['msgNumeroOP'] = 'Su transacción con número de pedido ' . $res['purchaseOperationNumber'] . ' fue Incompleta. Tener presente que esta operación NO HA GENERADO NINGUN COBRO en su tarjeta.';
					$o->setState(O::STATE_CANCELED)->save();
					$o->setStatus(O::STATE_CANCELED)->save();
					$o->addStatusToHistory($o->getStatus(), "Pago INCOMPLETO (resultado $authorizationResult). Código $errCod: $errMsg");
					$o->save();
				}
				# 2026-12-31
				# "Clean up Alignet Response controller and test to mage2pro conventions":
				# https://github.com/mage2pro/alignet/issues/30
				$req2 = df_request_o(); /** @var RequestHttp $req2 */
				$oid = (int)$req2->getPost('purchaseOperationNumber'); /** @var int $oid */
				$o = df_order($oid); /** @var O $o */
				$cid = (int)$o->getCustomerId(); /** @var int $cid */
				if ($cid) {
					df_customer_session()->setCustomerDataAsLoggedIn(df_customer_rep()->getById($cid));
					df_customer_session()->regenerateId();
				}
				$ss = df_checkout_session(); /** @var CheckoutSession $ss */
				# 2026-12-31
				# "Clean up Alignet Response controller and test to mage2pro conventions":
				# https://github.com/mage2pro/alignet/issues/30
				$ss->__call('setLastQuoteId', [$o->getQuoteId()]);
				$ss->__call('setLastSuccessQuoteId', [$o->getQuoteId()]);
				$ss->__call('setLastRealOrderId', [$o->getIncrementId()]);
				$ss->__call('setLastOrderId', [$o->getId()]);
				$ss->__call('setLastOrderStatus', [$o->getStatus()]);
				if ('00' === $authorizationResult) {
					df_redirect_to_success();
				}
				else {
					$ss->restoreQuote();
					$this->messageManager->addErrorMessage('Tu pago no se completó y no se hizo ningún cobro. Podés intentar con otra tarjeta o escribirnos al WhatsApp 2224-2028.');
					$pfCod = substr((string)preg_replace('/[^A-Za-z0-9]/', '', (string)dfa($res, 'errorCode', '')), 0, 6); /** @var string $pfCod */
					$pfVal = df_nes($pfCod) ? 'x' : $pfCod; /** @var string $pfVal */
					if (version_compare(PHP_VERSION, '7.3.0', '>=')) {
						setcookie('pago_fallido', $pfVal, ['expires' => time() + 300, 'httponly' => false, 'path' => '/', 'samesite' => 'Lax', 'secure' => true]);
					}
					else {
						setcookie('pago_fallido', $pfVal, time() + 300, '/; samesite=Lax', '', true, false);
					}
					df_redirect('checkout', ['_fragment' => 'payment', '_query' => ['cod' => $pfCod, 'pago' => 'fallido']]);
				}
			}
		}
		catch (Th $e) {
			df_log($e);
			throw $e;
		}
		# 2026-12-31
		# "Clean up Alignet Response controller and test to mage2pro conventions":
		# https://github.com/mage2pro/alignet/issues/30
		return $this->getResponse();
	}

	/**
	 * 2026-12-27 "Refactor PayMe response controller and PHP 7.1-compatible test for 4.0.6": https://github.com/mage2pro/alignet/issues/28
	 * 2026-12-31
	 * "Clean up Alignet Response controller and test to mage2pro conventions":
	 * https://github.com/mage2pro/alignet/issues/30
	 * @used-by self::execute()
	 * @used-by \Dfe\Alignet\Test\CaseT\Response::t02()
	 * @param array(string => mixed) $res
	 */
	function logPayme(array $res, int $oid, ?IAdapter $conn = null, string $table = ''):void {
		# 2026-12-31
		# "Clean up Alignet Response controller and test to mage2pro conventions":
		# https://github.com/mage2pro/alignet/issues/30
		$c = $conn ?: df_conn(); /** @var IAdapter|Mysql $c */
		$t = $table ?: df_table('payme_log'); /** @var string $t */
		$c->delete($t, ['? = purchaseOperationNumber' => $oid]);
		$s = function(string $k) use($res):string {return (string)dfa($res, $k, '');};
		$c->insert($t, [
			'authorizationCode' => $s('authorizationCode')
			,'authorizationResult' => $s('authorizationResult')
			,'bin' => $s('bin')
			,'brand' => $s('brand')
			,'cuota' => $s('cuota')
			,'errorCode' => $s('errorCode')
			,'errorMessage' => $s('errorMessage')
			,'fechaHora' => $s('fechaHora')
			,'id_order' => $oid
			,'montoAproxCuota' => $s('montoAproxCuota')
			,'numeroCip' => $s('numeroCip')
			,'paymentReferenceCode' => $s('paymentReferenceCode')
			,'paymethod' => $s('paymethod')
			,'plan' => $s('plan')
			,'purchaseAmount' => $s('purchaseAmount')
			,'purchaseCurrencyCode' => $s('purchaseCurrencyCode')
			,'purchaseOperationNumber' => $s('purchaseOperationNumber')
			,'purchaseVerification' => $s('purchaseVerification')
			,'reserved1' => $s('reserved1')
			,'reserved10' => $s('reserved10')
			,'reserved2' => $s('reserved2')
			,'reserved3' => $s('reserved3')
			,'reserved4' => $s('reserved4')
			,'reserved5' => $s('reserved5')
			,'reserved6' => $s('reserved6')
			,'reserved7' => $s('reserved7')
			,'reserved8' => $s('reserved8')
			,'reserved9' => $s('reserved9')
			,'resultadoOperacion' => $s('resultadoOperacion')
		]);
	}

	/**
	 * 2020-12-09
	 * @override
	 * @see CsrfAwareActionInterface::createCsrfValidationException()
	 * @used-by \Magento\Framework\App\Request\CsrfValidator::validateRequest()
	 */
	function createCsrfValidationException(IReq $request):?InvalidRequestException {return null;}

	/**
	 * 2020-12-09
	 * @override
	 * @see CsrfAwareActionInterface::validateForCsrf()
	 * @used-by \Magento\Framework\App\Request\CsrfValidator::validateRequest()
	 */
	function validateForCsrf(IReq $request):?bool {return true;}

	/**
	 * 2026-12-27 "Refactor PayMe response controller and PHP 7.1-compatible test for 4.0.6": https://github.com/mage2pro/alignet/issues/28
	 * @used-by self::execute()
	 * @param array(string => mixed) $a
	 */
	private static function field(array $a, string $k, string $d = '-'):string {
		$v = trim((string)dfa($a, $k, '')); /** @var string $v */
		return df_nes($v) ? $d : $v;
	}
}