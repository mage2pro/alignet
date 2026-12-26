<?php
# 2026-12-26 Dmitrii Fediuk https://github.com/dmitrii-fediuk
namespace Dfe\Alignet\Test\Unit;
use Dfe\Alignet\Controller\Classic\Response as Resp;
use Dfe\Alignet\Model\Client\Classic\Order\DataGetter as DG;
use Dfe\Alignet\Model\Session as Sess;
use Magento\Framework\App\Action\Context as Ctx;
use Magento\Framework\View\Result\PageFactory as PF;
use Magento\Sales\Api\OrderRepositoryInterface as ORepo;
use Magento\Sales\Model\OrderFactory as OF;
use PHPUnit\Framework\TestCase as _P;
use ReflectionClass as Rc;
# 2026-12-26 "Fix PHP 8.3 compatibility and PayMe response handling for 4.0.5": https://github.com/mage2pro/alignet/issues/27
final class Php83CompatibilityTest extends _P {
	# 2026-12-26 "Fix PHP 8.3 compatibility and PayMe response handling for 4.0.5": https://github.com/mage2pro/alignet/issues/27
	protected function setUp():void {
		$root = dirname(__DIR__, 2);
		spl_autoload_register(function(string $cls) use($root):void {
			if (str_starts_with($cls, 'Dfe\\Alignet\\')) {
				$f = $root . '/' . str_replace('\\', '/', substr($cls, 12)) . '.php';
				if (is_file($f)) {require_once $f;}
			}
		});
	}
	# 2026-12-26 "Fix PHP 8.3 compatibility and PayMe response handling for 4.0.5": https://github.com/mage2pro/alignet/issues/27
	function testDeclaredPropertiesAndParameterizedSql():void {
		$rcDg = new Rc(DG::class);
		$rcResp = new Rc(Resp::class);
		$this->assertTrue($rcDg->hasProperty('acquirerId'));
		$this->assertTrue($rcResp->hasProperty('orderRepository'));
		$deprecations = [];
		set_error_handler(function(int $no, string $str) use(&$deprecations):bool {
			if (E_DEPRECATED === $no) {
				$deprecations[] = $str;
			}
			return true;
		});
		try {
			new Resp(
				$this->createMock(Ctx::class)
				,$this->createMock(Sess::class)
				,$this->createMock(PF::class)
				,$this->createMock(OF::class)
				,$this->createMock(ORepo::class)
			);
		}
		finally {restore_error_handler();}
		$this->assertSame([], $deprecations);
		$src = file_get_contents($rcResp->getFileName());
		$this->assertStringContainsString('$connection->delete($tableName,', $src);
		$this->assertStringContainsString('$connection->insert($tableName,', $src);
		$this->assertStringNotContainsString('$connection->query($sqlDelete)', $src);
		$this->assertStringContainsString('pago_fallido', $src);
	}
}