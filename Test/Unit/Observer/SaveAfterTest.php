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
use MageOS\AdminActivityLog\Model\Processor;
use MageOS\AdminActivityLog\Observer\SaveAfter;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class SaveAfterTest extends TestCase
{
    private ActivityConfigInterface&MockObject $activityConfig;
    private LoggerInterface&MockObject $logger;
    private Processor&MockObject $processor;
    private SaveAfter $subject;

    protected function setUp(): void
    {
        $this->activityConfig = $this->createMock(ActivityConfigInterface::class);
        $this->activityConfig->method('isEnabled')->willReturn(true);

        $this->logger = $this->createMock(LoggerInterface::class);
        $this->processor = $this->createMock(Processor::class);

        $this->subject = new SaveAfter(
            $this->activityConfig,
            $this->logger,
            $this->processor
        );
    }

    private function createObserverWithObject(DataObject $object): Observer
    {
        return new Observer(['event' => new Event(['object' => $object])]);
    }

    private function createNewObject(array $data = []): OrigDataModel
    {
        return new OrigDataModel(array_merge($data, ['check_if_is_new' => true]));
    }

    public function testCallsModelAddAfterForNewNonSystemConfigObject(): void
    {
        $object = $this->createNewObject();

        $this->processor->method('getInitAction')->willReturn('catalog_product_save');
        $this->processor->expects($this->once())->method('modelAddAfter')->with($object);
        $this->processor->expects($this->never())->method('modelEditAfter');

        $this->subject->execute($this->createObserverWithObject($object));
    }

    public function testCallsModelEditAfterForNewSystemConfigObject(): void
    {
        $object = $this->createNewObject();

        $this->processor->method('getInitAction')->willReturn(SaveAfter::SYSTEM_CONFIG);
        $this->processor->expects($this->once())->method('modelEditAfter')->with($object);
        $this->processor->expects($this->never())->method('modelAddAfter');

        $this->subject->execute($this->createObserverWithObject($object));
    }

    public function testDoesNotPolluteOrigDataForNewObjects(): void
    {
        $object = $this->createNewObject([
            'entity_id' => 42,
            'name' => 'Product',
            'sku' => 'ABC',
        ]);

        $this->processor->method('getInitAction')->willReturn('catalog_product_save');

        $this->subject->execute($this->createObserverWithObject($object));

        // orig_data must stay empty for a freshly inserted entity so downstream
        // <event_prefix>_save_commit_after observers can detect new entities via
        // empty(getOrigData('entity_id')) (the standard Magento idiom).
        $this->assertNull($object->getOrigData('entity_id'));
        $this->assertNull($object->getOrigData('name'));
        $this->assertNull($object->getOrigData('sku'));
    }

    public function testCallsModelEditAfterForExistingValidObject(): void
    {
        $object = new DataObject(['check_if_is_new' => false]);

        $this->processor->method('validate')->willReturn(true);
        $this->processor->method('getEventConfig')->willReturn(null);
        $this->processor->expects($this->once())->method('modelEditAfter')->with($object);
        $this->processor->expects($this->never())->method('modelDeleteAfter');

        $this->subject->execute($this->createObserverWithObject($object));
    }

    public function testCallsModelDeleteAfterForMassCancelAction(): void
    {
        $object = new DataObject(['check_if_is_new' => false]);

        $this->processor->method('validate')->willReturn(true);
        $this->processor->method('getEventConfig')
            ->with('action')
            ->willReturn(SaveAfter::ACTION_MASSCANCEL);

        $this->processor->expects($this->once())->method('modelDeleteAfter')->with($object);
        $this->processor->expects($this->once())->method('modelEditAfter')->with($object);

        $this->subject->execute($this->createObserverWithObject($object));
    }

    public function testSkipsExistingObjectWhenValidationFails(): void
    {
        $object = new DataObject(['check_if_is_new' => false]);

        $this->processor->method('validate')->willReturn(false);
        $this->processor->expects($this->never())->method('modelEditAfter');
        $this->processor->expects($this->never())->method('modelDeleteAfter');
        $this->processor->expects($this->never())->method('modelAddAfter');

        $this->subject->execute($this->createObserverWithObject($object));
    }
}
