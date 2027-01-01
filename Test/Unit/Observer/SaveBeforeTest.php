<?php
/**
 * MageOS
 *
 * @category   MageOS
 * @package    MageOS_AdminActivityLog
 * @copyright  Copyright (C) 2025 MageOS (https://mage-os.org/)
 * @license    https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 */

declare(strict_types=1);

namespace MageOS\AdminActivityLog\Test\Unit\Observer;

use Magento\Framework\DataObject;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use MageOS\AdminActivityLog\Api\ActivityConfigInterface;
use MageOS\AdminActivityLog\Api\ActivityRepositoryInterface;
use MageOS\AdminActivityLog\Model\Activity\ThemeConfig;
use MageOS\AdminActivityLog\Model\Processor;
use MageOS\AdminActivityLog\Observer\SaveBefore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class SaveBeforeTest extends TestCase
{
    private ActivityConfigInterface&MockObject $activityConfig;
    private LoggerInterface&MockObject $logger;
    private Processor&MockObject $processor;
    private ActivityRepositoryInterface&MockObject $activityRepository;
    private SaveBefore $subject;

    protected function setUp(): void
    {
        $this->activityConfig = $this->createMock(ActivityConfigInterface::class);
        $this->activityConfig->method('isEnabled')->willReturn(true);

        $this->logger = $this->createMock(LoggerInterface::class);
        $this->processor = $this->createMock(Processor::class);
        $this->activityRepository = $this->createMock(ActivityRepositoryInterface::class);

        $this->subject = new SaveBefore(
            $this->activityConfig,
            $this->logger,
            $this->processor,
            $this->activityRepository
        );
    }

    private function createObserverWithObject(DataObject $object): Observer
    {
        return new Observer(['event' => new Event(['object' => $object])]);
    }

    private function createObject(mixed $id = null): OrigDataModel
    {
        return new OrigDataModel(['id' => $id]);
    }

    public function testSetsCheckIfIsNewTrueWhenIdIsZero(): void
    {
        $object = $this->createObject(0);
        $this->processor->method('validate')->willReturn(false);

        $this->subject->execute($this->createObserverWithObject($object));

        $this->assertTrue($object->getCheckIfIsNew());
    }

    public function testSetsCheckIfIsNewFalseWhenIdIsNonZero(): void
    {
        $object = $this->createObject(42);
        $this->processor->method('validate')->willReturn(false);

        $this->subject->execute($this->createObserverWithObject($object));

        $this->assertFalse($object->getCheckIfIsNew());
    }

    public function testLoadsOrigDataWhenProcessorValidates(): void
    {
        $object = $this->createObject(10);
        $oldData = new DataObject(['name' => 'Old Name', 'status' => 'active']);

        $this->processor->method('validate')->willReturn(true);
        $this->activityRepository->method('getOldData')->willReturn($oldData);

        $this->subject->execute($this->createObserverWithObject($object));

        $this->assertSame('Old Name', $object->getOrigData('name'));
        $this->assertSame('active', $object->getOrigData('status'));
    }

    public function testSkipsOrigDataWhenProcessorDoesNotValidate(): void
    {
        $object = $this->createObject(10);
        $this->processor->method('validate')->willReturn(false);

        $this->activityRepository->expects($this->never())
            ->method('getOldData');

        $this->subject->execute($this->createObserverWithObject($object));
    }

    public function testSkipsOrigDataForThemeConfiguration(): void
    {
        $object = $this->createObject(10);
        $this->processor->method('validate')->willReturn(true);
        $this->processor->method('getEventConfig')
            ->with('module')
            ->willReturn(ThemeConfig::MODULE_THEME_CONFIGURATION);

        $this->activityRepository->expects($this->never())
            ->method('getOldData');

        $this->subject->execute($this->createObserverWithObject($object));
    }

    public function testReturnsEarlyWhenGetOldDataReturnsFalse(): void
    {
        $object = $this->createObject(10);
        $this->processor->method('validate')->willReturn(true);
        $this->activityRepository->method('getOldData')->willReturn(false);

        $this->subject->execute($this->createObserverWithObject($object));

        $this->assertSame([], $object->getOrigData());
    }

    public function testSetsCheckIfIsNewTrueWhenIdIsNull(): void
    {
        $object = $this->createObject(null);
        $this->processor->method('validate')->willReturn(false);

        $this->subject->execute($this->createObserverWithObject($object));

        $this->assertTrue($object->getCheckIfIsNew());
    }

    #[DataProvider('storedDataProvider')]
    public function testDecidesWhetherTheEntityIsNew(
        int|string|null $entityId,
        bool $hasStoredData,
        bool $expectedNew
    ): void {
        $object = $this->createObject($entityId);
        $this->processor->method('validate')->willReturn(true);
        $this->activityRepository->method('getOldData')->willReturn(
            $hasStoredData ? new DataObject(['id' => $entityId, 'name' => 'Stored']) : false
        );

        $this->subject->execute($this->createObserverWithObject($object));

        $this->assertSame($expectedNew, $object->getCheckIfIsNew());
        $this->assertSame($hasStoredData ? 'Stored' : null, $object->getOrigData('name'));
    }

    /**
     * @return array<string, array{int|string|null, bool, bool}>
     */
    public static function storedDataProvider(): array
    {
        return [
            'no ID' => [null, false, true],
            'empty ID' => ['', false, true],
            'numeric ID, stored' => [42, true, false],
            'numeric string ID, stored' => ['42', true, false],
            'string key, stored (e.g. an existing inventory source)' => ['warehouse_de', true, false],
            'string key, not stored yet (a new inventory source)' => ['warehouse_at', false, true],
        ];
    }

    /**
     * getOldData() also returns false for an existing entity whose model has no registered factory
     */
    #[DataProvider('loadedModelProvider')]
    public function testDecidesByTheLoadedModelWhenThereIsNoStoredData(
        string $entityId,
        string $originalId,
        bool $expectedNew
    ): void {
        $object = $this->createObject($entityId);
        $object->setOrigData('id', $originalId);
        $object->setOrigData('enabled', '1');
        $this->processor->method('validate')->willReturn(true);
        $this->activityRepository->method('getOldData')->willReturn(false);

        $this->subject->execute($this->createObserverWithObject($object));

        $this->assertSame($expectedNew, $object->getCheckIfIsNew());
        $this->assertSame('1', $object->getOrigData('enabled'));
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function loadedModelProvider(): array
    {
        return [
            'string key' => ['warehouse_de', 'warehouse_de', false],
            'string key with leading digits' => ['123_wh', '123_wh', false],
            'string key changed after loading' => ['warehouse_at', 'warehouse_de', true],
        ];
    }
}
