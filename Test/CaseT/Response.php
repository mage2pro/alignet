<?php
# 2026-12-27 Dmitrii Fediuk https://github.com/dmitrii-fediuk
namespace Dfe\Alignet\Test\CaseT;
use Dfe\Alignet\Controller\Classic\Response as Resp;
use Dfe\Alignet\Model\Client\Classic\Order\DataGetter as DG;
use Dfe\Alignet\Model\Order\ExtOrderId as EOI;
use Dfe\Alignet\Model\Session as S;
use Magento\Framework\App\Action\Context as Ctx;
use Magento\Framework\DB\Adapter\AdapterInterface as IAdapter;
use Magento\Framework\Stdlib\DateTime\DateTime as DT;
use Magento\Framework\View\Result\PageFactory as PF;
use Magento\Sales\Api\OrderRepositoryInterface as IOR;
use Magento\Sales\Model\OrderFactory as OF;
use ReflectionClass as RC;
# 2026-12-27 "Refactor PayMe response controller and PHP 7.1-compatible test for 4.0.6": https://github.com/mage2pro/alignet/issues/28
final class Response extends \Df\Core\TestCase {
	/** 2026-12-27 "Refactor PayMe response controller and PHP 7.1-compatible test for 4.0.6": https://github.com/mage2pro/alignet/issues/28 */
	function t00():void {}

	/**
	 * 2026-12-27 "Refactor PayMe response controller and PHP 7.1-compatible test for 4.0.6": https://github.com/mage2pro/alignet/issues/28
	 * @test
	 */
	function t01():void {
		$rcDg = new RC(DG::class); /** @var RC $rcDg */
		$rcResp = new RC(Resp::class); /** @var RC $rcResp */
		foreach (['acquirerId', 'currency_iso', 'idCommerce', 'idEntCommerce', 'key', 'keywallet', 'modalVPOS2', 'tipoModal'] as $p) { /** @var string $p */
			$this->assertTrue($rcDg->hasProperty($p));
		}
		$this->assertTrue($rcResp->hasProperty('orderRepository'));
		$deprecations = []; /** @var string[] $deprecations */
		set_error_handler(function(int $no, string $str) use(&$deprecations):bool {
			if (E_DEPRECATED === $no) {
				$deprecations[] = $str;
			}
			return true;
		});
		try {
			new DG($this->createMock(EOI::class), $this->createMock(DT::class), $this->createMock(S::class));
			new Resp(
				$this->createMock(Ctx::class)
				,$this->createMock(S::class)
				,$this->createMock(PF::class)
				,$this->createMock(OF::class)
				,$this->createMock(IOR::class)
			);
		}
		finally {restore_error_handler();}
		$this->assertSame([], $deprecations);
	}

	/**
	 * 2026-12-27 "Refactor PayMe response controller and PHP 7.1-compatible test for 4.0.6": https://github.com/mage2pro/alignet/issues/28
	 * @test
	 */
	function t02():void {
		$resp = new Resp(
			$this->createMock(Ctx::class)
			,$this->createMock(S::class)
			,$this->createMock(PF::class)
			,$this->createMock(OF::class)
			,$this->createMock(IOR::class)
		); /** @var Resp $resp */
		$conn = $this->createMock(IAdapter::class); /** @var IAdapter $conn */
		$delCalls = []; /** @var array $delCalls */
		$insCalls = []; /** @var array $insCalls */
		$conn->expects($this->once())->method('delete')->willReturnCallback(function(string $t, $w) use(&$delCalls):int {
			$delCalls[] = [$t, $w];
			return 1;
		});
		$conn->expects($this->once())->method('insert')->willReturnCallback(function(string $t, array $d) use(&$insCalls):int {
			$insCalls[] = [$t, $d];
			return 1;
		});
		$resp->logPayme([
			'authorizationCode' => '123456'
			,'authorizationResult' => '00'
			,'purchaseOperationNumber' => '00000042'
		], 42, $conn, 'payme_log');
		$this->assertSame([['payme_log', ['purchaseOperationNumber = ?' => 42]]], $delCalls);
		$this->assertSame(1, count($insCalls));
		$this->assertSame('payme_log', $insCalls[0][0]);
		$this->assertSame(29, count($insCalls[0][1]));
		$this->assertSame(42, $insCalls[0][1]['id_order']);
		$this->assertSame('00', $insCalls[0][1]['authorizationResult']);
		$this->assertSame('00000042', $insCalls[0][1]['purchaseOperationNumber']);
		$this->assertSame('', $insCalls[0][1]['reserved1']);
	}
}