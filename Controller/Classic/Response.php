<?php
namespace Dfe\Alignet\Controller\Classic;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Payment\Model\MethodInterface as IM;
use Magento\Sales\Model\Order as O;
use Magento\Sales\Model\Order\Payment as OP;
use Throwable as Th;
# 2020-12-09, 2025-09-23 Dmitrii Fediuk https://github.com/dmitrii-fediuk
# "Refactor the `Alignet_Paymecheckout` module": https://github.com/innomuebles/m2/issues/10
/** @final Unable to use the PHP «final» keyword here because of the M2 code generation. */
class Response extends \Magento\Framework\App\Action\Action implements CsrfAwareActionInterface {
	 /**
	 * @var \Dfe\Alignet\Model\Session
	 */
	protected $session;

	/**
	 * @var \Magento\Framework\View\Result\PageFactory
	 */
	protected $resultPageFactory;


	/**
	 * @var \Magento\Sales\Model\OrderFactory
	 */
	protected $_orderFactory;
	# 2026-12-26 "Fix PHP 8.3 compatibility and PayMe response handling for 4.0.5": https://github.com/mage2pro/alignet/issues/27
	/** @var \Magento\Sales\Api\OrderRepositoryInterface */
	protected $orderRepository;


	/**
	 * @param \Magento\Framework\App\Action\Context $context
	 * @param \Dfe\Alignet\Model\Session $session
	 */
	function __construct(
		\Magento\Framework\App\Action\Context $context,
		\Dfe\Alignet\Model\Session $session,
		\Magento\Framework\View\Result\PageFactory $resultPageFactory,
		\Magento\Sales\Model\OrderFactory $orderFactory,
		\Magento\Sales\Api\OrderRepositoryInterface $orderRepository
	) {
		parent::__construct($context);
		$this->session = $session;
		$this->resultPageFactory = $resultPageFactory;
		$this->_orderFactory = $orderFactory;
		$this->orderRepository = $orderRepository;
	}

	/**
	 */
	function execute():void {
		try {
			$res = $this->getRequest()->getPostValue(); /** @var array(string => mixed) $res */
			df_log_l($this, $res, dfa($res, 'purchaseOperationNumber'));
			# 2026-12-26 "Fix PHP 8.3 compatibility and PayMe response handling for 4.0.5": https://github.com/mage2pro/alignet/issues/27
			$raw = $res;
			$this->session->setPostdata($res);
			$authorizationResult = trim($res['authorizationResult']) == "" ? "-" : $res['authorizationResult'];
			$res['paymentReferenceCode'] = trim(isset($res['paymentReferenceCode'])) == "" ? "-" : $res['paymentReferenceCode'];
			$res['purchaseVerification'] =trim(isset($res['purchaseVerification'])) == "" ? "-" : $res['purchaseVerification'];
			$res['purchaseOperationNumber'] = str_pad($res['purchaseOperationNumber'], 8, "0", STR_PAD_LEFT);
			$res['plan'] = trim(isset($res['plan'])) == "" ? "-" : $res['plan'];
			$res['cuota'] =  trim(isset($res['cuota'])) == "" ? "-" : $res['cuota'];
			$res['montoAproxCuota'] =  trim(isset($res['montoAproxCuota'])) == "" ? "-" : $res['montoAproxCuota'];
			$res['resultadoOperacion'] =  trim(isset($res['resultadoOperacion'])) == "" ? "-" : $res['resultadoOperacion'];
			$res['paymethod'] =  trim(isset($res['paymethod'])) == "" ? "-" : $res['paymethod'];
			$res['fechaHora'] =  trim(isset($res['fechaHora'])) == "" ? "-" : $res['fechaHora'];
			$res['numeroCip'] =  trim(isset($res['numeroCip'])) == "" ? "-" : $res['numeroCip'];
			$res['brand'] =  trim(isset($res['brand'])) == "" ? "-" : $res['brand'];
			$orderId = (int) substr($res['purchaseOperationNumber'],4,6);
			# 2026-12-26 "Fix PHP 8.3 compatibility and PayMe response handling for 4.0.5": https://github.com/mage2pro/alignet/issues/27
			if ($orderId && !$this->_orderFactory->create()->load($orderId)->getId()) {
				df_log_l($this, ['error' => 'pedido inexistente', 'orderId' => $orderId], 'missing-order');
				$this->messageManager->addErrorMessage('Tu pago no se completó y no se hizo ningún cobro. Podés intentar con otra tarjeta o escribirnos al WhatsApp 2224-2028.');
				$this->_redirect('checkout/cart');
			}
			else {
				if ($orderId) {
					$o = df_order($orderId); /** @var O $o */
				}
				else {
					df_error($res['answerMessage']);
				}
				$iso_code = $res['purchaseCurrencyCode'] ;
				switch ($iso_code) {
					case '840':
						$res['purchaseCurrencyCode'] = 'USD ';
						break;
					case '604':
						$res['purchaseCurrencyCode'] = 'S/ ';
						break;
					 case '068':
						$res['purchaseCurrencyCode'] = ' BS ';
						break;
					 case '188':
						$res['purchaseCurrencyCode'] = 'CRC ';
						break;
					default:
						$res['purchaseCurrencyCode'] = 'USD';
						break;
				}
				$res['orden'] =  $orderId;
				# 2026-12-26 "Fix PHP 8.3 compatibility and PayMe response handling for 4.0.5": https://github.com/mage2pro/alignet/issues/27
				try {
					$usd = '840' === (string)dfa($raw, 'purchaseCurrencyCode');
					$pfx = $usd ? 'payment/payme_gateway/pos_parameters_dolares/' : 'payment/payme_gateway/pos_parameters_soles/';
					$sfx = $usd ? '_dls' : '';
					$pvRecv = strtolower(trim((string)dfa($raw, 'purchaseVerification')));
					$pvCalc = hash('sha512',
						df_cfg($pfx . 'payme_adquir_id' . $sfx) . df_cfg($pfx . 'payme_comerce_id' . $sfx)
						. dfa($raw, 'purchaseOperationNumber') . dfa($raw, 'purchaseAmount') . dfa($raw, 'purchaseCurrencyCode')
						. dfa($raw, 'authorizationResult') . df_cfg($pfx . 'payme_vpos_id' . $sfx)
					);
					if ('' === $pvRecv) {
						df_log_l($this, ['ar' => $authorizationResult, 'firma' => 'vacia', 'orderId' => $orderId], 'signature');
					}
					elseif (!hash_equals($pvCalc, $pvRecv)) {
						df_log_l($this, ['ar' => $authorizationResult, 'firma' => 'NO coincide', 'orderId' => $orderId], 'signature');
						$o->addStatusToHistory($o->getStatus(), 'ATENCIÓN: la firma purchaseVerification de la respuesta PayMe NO coincide (solo registro, no se rechazó).');
						$o->save();
					}
				}
				catch (Th $sigE) {df_log($sigE);}
				$objectManager = \Magento\Framework\App\ObjectManager::getInstance();
				$resource = $objectManager->get('Magento\Framework\App\ResourceConnection');
				$connection = $resource->getConnection();
				$tableName = $resource->getTableName('payme_log');
				# 2026-12-26 "Fix PHP 8.3 compatibility and PayMe response handling for 4.0.5": https://github.com/mage2pro/alignet/issues/27
				$connection->delete($tableName, ['purchaseOperationNumber = ?' => $orderId]);
				$connection->insert($tableName, [
					'authorizationCode' => (string)($res['authorizationCode'] ?? '')
					,'authorizationResult' => (string)($res['authorizationResult'] ?? '')
					,'bin' => (string)($res['bin'] ?? '')
					,'brand' => (string)($res['brand'] ?? '')
					,'cuota' => (string)($res['cuota'] ?? '')
					,'errorCode' => (string)($res['errorCode'] ?? '')
					,'errorMessage' => (string)($res['errorMessage'] ?? '')
					,'fechaHora' => (string)($res['fechaHora'] ?? '')
					,'id_order' => $orderId
					,'montoAproxCuota' => (string)($res['montoAproxCuota'] ?? '')
					,'numeroCip' => (string)($res['numeroCip'] ?? '')
					,'paymentReferenceCode' => (string)($res['paymentReferenceCode'] ?? '')
					,'paymethod' => (string)($res['paymethod'] ?? '')
					,'plan' => (string)($res['plan'] ?? '')
					,'purchaseAmount' => (string)($res['purchaseAmount'] ?? '')
					,'purchaseCurrencyCode' => (string)($res['purchaseCurrencyCode'] ?? '')
					,'purchaseOperationNumber' => (string)($res['purchaseOperationNumber'] ?? '')
					,'purchaseVerification' => (string)($res['purchaseVerification'] ?? '')
					,'reserved1' => (string)($res['reserved1'] ?? '')
					,'reserved10' => (string)($res['reserved10'] ?? '')
					,'reserved2' => (string)($res['reserved2'] ?? '')
					,'reserved3' => (string)($res['reserved3'] ?? '')
					,'reserved4' => (string)($res['reserved4'] ?? '')
					,'reserved5' => (string)($res['reserved5'] ?? '')
					,'reserved6' => (string)($res['reserved6'] ?? '')
					,'reserved7' => (string)($res['reserved7'] ?? '')
					,'reserved8' => (string)($res['reserved8'] ?? '')
					,'reserved9' => (string)($res['reserved9'] ?? '')
					,'resultadoOperacion' => (string)($res['resultadoOperacion'] ?? '')
				]);
				if ($authorizationResult == '00') {
					$op = dfp($o); /** @var OP $op */
					dfp_action($op, IM::ACTION_AUTHORIZE_CAPTURE);
					$o->save();
					if (!df_my_local()) {
						dfp_mail($o);
					}
					$res = [
						'msgFecha' => "Este pedido fue generado el {$res['txDateTime']}, en breve recibirá un correo a {$res['shippingEmail']} con la confirmación del pago el cual debe imprimir y/o guardar"
						,'msgNumeroOP' => 'Su transacción con número de pedido '.$res['purchaseOperationNumber'].' fue autorizada con éxito.'
						,'responseMSG' => 'Transacción Autorizada'
						,'titleColor' => 'success'
					] + $res;
					/*$o->setState(O::STATE_PROCESSING)->save();
					$o->setStatus(O::STATE_PROCESSING)->save();
					$o->addStatusToHistory($o->getStatus(), 'El pedido ha sido procesado Correctamente');
					$objectManager = \Magento\Framework\App\ObjectManager::getInstance();
					$objectManager->create('Magento\Sales\Model\OrderNotifier')->notify($o);
					$o->save();*/
				}
				elseif ($authorizationResult == '01') {
					$fechaHora = date("d/m/Y H:i:s");
					$res['msgNumeroOP'] = 'Su transacción con número de pedido '.$res['purchaseOperationNumber'].' fue Denegada.  Tener presente que esta operación NO HA GENERADO NINGUN COBRO en su tarjeta.';
					$res['responseMSG'] = 'Transacción Denegada';
					$res['titleColor'] = 'danger';
					$o->setState(O::STATE_CANCELED)->save();
					$o->setStatus(O::STATE_CANCELED)->save();
					# 2026-12-26 "Fix PHP 8.3 compatibility and PayMe response handling for 4.0.5": https://github.com/mage2pro/alignet/issues/27
					$o->addStatusToHistory($o->getStatus(), 'Pago DENEGADO por el banco (resultado 01). Código ' . trim((string)($res['errorCode'] ?? '-')) . ': ' . ($res['errorMessage'] ?? '-'));
					$o->save();
				}
				elseif ($authorizationResult == '05') {
					$res['msgFecha'] ='-';
					$res['answerMessage'] ='Transacción Cancelada';
					$res['msgNumeroOP'] = 'Su transacción con número de pedido '.$res['purchaseOperationNumber'].' fue Cancelada. Tener presente que esta operación NO HA GENERADO NINGUN COBRO en su tarjeta.';
					$res['responseMSG'] = 'Transacción Cancelada';
					$res['titleColor'] = 'danger';
					$o->setState(O::STATE_CANCELED)->save();
					$o->setStatus(O::STATE_CANCELED)->save();
					# 2026-12-26 "Fix PHP 8.3 compatibility and PayMe response handling for 4.0.5": https://github.com/mage2pro/alignet/issues/27
					$o->addStatusToHistory($o->getStatus(), 'Pago CANCELADO o rechazado en PayMe (resultado 05). Código ' . trim((string)($res['errorCode'] ?? '-')) . ': ' . ($res['errorMessage'] ?? '-'));
					$o->save();
				}
				elseif ($authorizationResult == '03') {
					if ($res['brand'] == 6 || $res['brand'] == 25) {
						$res['brand'] = "PAGO EFECTIVO";
					}
					elseif ($res['brand'] == 7 || $res['brand']== 34) {
						$res['brand'] = "SAFETYPAY";
					}
					else {
						$res['brand'] = "-";
					}
					$res['msgFecha'] = '-';
					$res['answerMessage'] ='Transacción Pendiente';
					$res['msgNumeroOP'] = 'Su transacción '.$res['purchaseOperationNumber'].' se encuentra pendiente de pago. Por favor acérquese a la agencia bancaria más cercana para realizar el pago con el siguiente código: <p class="pagoefectivo-cip">CIP: <b> '.$res['numeroCip'].'</b></p>';
					$res['responseMSG'] = 'Transacción Pendiente';
					$res['titleColor'] = 'success';
					$o->setState(O::STATE_PENDING_PAYMENT)->save();
					$o->setStatus(O::STATE_PENDING_PAYMENT)->save();
					# 2026-12-26 "Fix PHP 8.3 compatibility and PayMe response handling for 4.0.5": https://github.com/mage2pro/alignet/issues/27
					$o->addStatusToHistory($o->getStatus(), 'Pago PENDIENTE (resultado 03, CIP ' . $res['numeroCip'] . ').');
					$o->save();
				}
				else {
					$res['msgFecha'] = '-';
					$res['responseMSG'] = 'Incompleta';
					$res['titleColor'] = 'danger';
					$res['msgNumeroOP'] = 'Su transacción con número de pedido '.$res['purchaseOperationNumber'].' fue Incompleta. Tener presente que esta operación NO HA GENERADO NINGUN COBRO en su tarjeta.';
					$o->setState(O::STATE_CANCELED)->save();
					$o->setStatus(O::STATE_CANCELED)->save();
					# 2026-12-26 "Fix PHP 8.3 compatibility and PayMe response handling for 4.0.5": https://github.com/mage2pro/alignet/issues/27
					$o->addStatusToHistory($o->getStatus(), 'Pago INCOMPLETO (resultado ' . $authorizationResult . '). Código ' . trim((string)($res['errorCode'] ?? '-')) . ': ' . ($res['errorMessage'] ?? '-'));
					$o->save();
				}
				$oid = (int)df_request_o()->getPost('purchaseOperationNumber'); /** @var int $oid */
				$o = df_order($oid); /** @var O $o */
				$cid = (int)$o->getCustomerId(); /** @var int $cid */
				if ($cid) {
					df_customer_session()->setCustomerDataAsLoggedIn(df_customer_rep()->getById($cid));
					df_customer_session()->regenerateId();
				}
				$ss = df_checkout_session(); /** @var CheckoutSession $ss */
				$ss->setLastQuoteId($o->getQuoteId());
				$ss->setLastSuccessQuoteId($o->getQuoteId());
				$ss->setLastRealOrderId($o->getIncrementId());
				$ss->setLastOrderId($o->getId());
				$ss->setLastOrderStatus($o->getStatus());
				if ('00' === $authorizationResult) {
					df_redirect_to_success();
				}
				else {
					$ss->restoreQuote();
					# 2026-12-26 "Fix PHP 8.3 compatibility and PayMe response handling for 4.0.5": https://github.com/mage2pro/alignet/issues/27
					$this->messageManager->addErrorMessage('Tu pago no se completó y no se hizo ningún cobro. Podés intentar con otra tarjeta o escribirnos al WhatsApp 2224-2028.');
					$pfCod = substr(preg_replace('/[^A-Za-z0-9]/', '', (string)($res['errorCode'] ?? '')), 0, 6);
					setcookie('pago_fallido', '' !== $pfCod ? $pfCod : 'x', ['expires' => time() + 300, 'httponly' => false, 'path' => '/', 'samesite' => 'Lax', 'secure' => true]);
					df_redirect('checkout', ['_fragment' => 'payment', '_query' => ['cod' => $pfCod, 'pago' => 'fallido']]);
				}
			}
		}
		catch (\Exception $e) {
			df_log($e);
			throw $e;
		}
	}

	function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
	{
		return null;
	}

	function validateForCsrf(RequestInterface $request): ?bool
	{
		return true;
	}
}