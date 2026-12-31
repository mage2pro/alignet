<?php
# 2026-12-27 Dmitrii Fediuk https://github.com/dmitrii-fediuk
namespace Dfe\Alignet\Test\CaseT;
use Df\Core\TestCase as _P;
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
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use ReflectionClass as RC;
/**
 * 2026-12-27
 * "Refactor PayMe response controller and PHP 7.1-compatible test for 4.0.6":
 * https://github.com/mage2pro/alignet/issues/28
 * 2026-12-27
 * "Harden Dfe\Alignet\Test\CaseT\Response for PHPUnit duration budget":
 * https://github.com/mage2pro/alignet/issues/29
 */
final class Response extends _P {
	/**
	 * 2026-12-27
	 * "Refactor PayMe response controller and PHP 7.1-compatible test for 4.0.6":
	 * https://github.com/mage2pro/alignet/issues/28
	 * 2026-12-27
	 * "Harden Dfe\Alignet\Test\CaseT\Response for PHPUnit duration budget":
	 * https://github.com/mage2pro/alignet/issues/29
	 * 2026-12-31
	 * "Clean up Alignet Response controller and test to mage2pro conventions":
	 * https://github.com/mage2pro/alignet/issues/30
	 * @test
	 */
	#[Test]
	function t00():void {self::assertTrue(class_exists(Resp::class));}

	/**
	 * 2026-12-27
	 * "Refactor PayMe response controller and PHP 7.1-compatible test for 4.0.6":
	 * https://github.com/mage2pro/alignet/issues/28
	 * 2026-12-31
	 * "Clean up Alignet Response controller and test to mage2pro conventions":
	 * https://github.com/mage2pro/alignet/issues/30
	 * @test
	 */
	#[Test]
	function t01():void {
		$rcDg = new RC(DG::class); /** @var RC $rcDg */
		$rcResp = new RC(Resp::class); /** @var RC $rcResp */
		# 2026-12-27
		# "Harden Dfe\Alignet\Test\CaseT\Response for PHPUnit duration budget":
		# https://github.com/mage2pro/alignet/issues/29
		foreach (['acquirerId', 'currency_iso', 'idCommerce', 'idEntCommerce', 'key', 'keywallet', 'modalVPOS2', 'tipoModal'] as $p) { /** @var string $p */
			self::assertTrue($rcDg->hasProperty($p));
		}
		self::assertTrue($rcResp->hasProperty('orderRepository'));
		$deprecations = []; /** @var string[] $deprecations */
		set_error_handler(function(int $no, string $str) use(&$deprecations):bool {
			if (E_DEPRECATED === $no) {
				$deprecations[] = $str;
			}
			return true;
		});
		try {
			# 2026-12-31
			# "Clean up Alignet Response controller and test to mage2pro conventions":
			# https://github.com/mage2pro/alignet/issues/30
			new DG(self::createStub(EOI::class), self::createStub(DT::class), self::createStub(S::class));
			new Resp(
				self::createStub(Ctx::class)
				,self::createStub(S::class)
				,self::createStub(PF::class)
				,self::createStub(OF::class)
				,self::createStub(IOR::class)
			);
		}
		finally {restore_error_handler();}
		self::assertSame([], $deprecations);
	}

	/**
	 * 2026-12-27
	 * "Refactor PayMe response controller and PHP 7.1-compatible test for 4.0.6":
	 * https://github.com/mage2pro/alignet/issues/28
	 * 2026-12-31
	 * "Clean up Alignet Response controller and test to mage2pro conventions":
	 * https://github.com/mage2pro/alignet/issues/30
	 * @test
	 */
	#[Test]
	function t02():void {
		# 2026-12-31
		# "Clean up Alignet Response controller and test to mage2pro conventions":
		# https://github.com/mage2pro/alignet/issues/30
		$resp = new Resp(
			self::createStub(Ctx::class)
			,self::createStub(S::class)
			,self::createStub(PF::class)
			,self::createStub(OF::class)
			,self::createStub(IOR::class)
		); /** @var Resp $resp */
		# 2026-12-27
		# "Harden Dfe\Alignet\Test\CaseT\Response for PHPUnit duration budget":
		# https://github.com/mage2pro/alignet/issues/29
		$conn = $this->createMock(IAdapter::class); /** @var IAdapter&MockObject $conn */
		$delCalls = []; /** @var array $delCalls */
		$insCalls = []; /** @var array $insCalls */
		$conn->expects(self::once())->method('delete')->willReturnCallback(function(string $t, $w) use(&$delCalls):int {
			$delCalls[] = [$t, $w];
			return 1;
		});
		$conn->expects(self::once())->method('insert')->willReturnCallback(function(string $t, array $d) use(&$insCalls):int {
			$insCalls[] = [$t, $d];
			return 1;
		});
		$resp->logPayme([
			'authorizationCode' => '123456'
			,'authorizationResult' => '00'
			,'purchaseOperationNumber' => '00000042'
		], 42, $conn, 'payme_log');
		# 2026-12-31
		# "Clean up Alignet Response controller and test to mage2pro conventions":
		# https://github.com/mage2pro/alignet/issues/30
		self::assertSame([['payme_log', ['? = purchaseOperationNumber' => 42]]], $delCalls);
		self::assertSame(1, count($insCalls));
		self::assertSame('payme_log', $insCalls[0][0]);
		self::assertSame(29, count($insCalls[0][1]));
		self::assertSame(42, $insCalls[0][1]['id_order']);
		self::assertSame('00', $insCalls[0][1]['authorizationResult']);
		self::assertSame('00000042', $insCalls[0][1]['purchaseOperationNumber']);
		self::assertSame('', $insCalls[0][1]['reserved1']);
	}

	/**
	 * 2026-12-27
	 * "Harden Dfe\Alignet\Test\CaseT\Response for PHPUnit duration budget":
	 * https://github.com/mage2pro/alignet/issues/29
	 * @override
	 * @see _P::setUp()
	 * @used-by \PHPUnit\Framework\TestCase::runBare()
	 */
	protected function setUp():void {}
}