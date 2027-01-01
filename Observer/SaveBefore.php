<?php
/**
 * MageOS
 *
 * @category   MageOS
 * @package    MageOS_AdminActivityLog
 * @copyright  Copyright (C) 2018 Kiwi Commerce Ltd (https://kiwicommerce.co.uk/)
 * @copyright  Copyright (C) 2025 MageOS (https://mage-os.org/)
 * @license    https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 */

declare(strict_types=1);

namespace MageOS\AdminActivityLog\Observer;

use Magento\Framework\Event\Observer;
use MageOS\AdminActivityLog\Api\ActivityConfigInterface;
use MageOS\AdminActivityLog\Api\ActivityRepositoryInterface;
use MageOS\AdminActivityLog\Model\Activity\ThemeConfig;
use MageOS\AdminActivityLog\Model\Processor;
use Psr\Log\LoggerInterface;

class SaveBefore extends AbstractActivityObserver
{
    public function __construct(
        ActivityConfigInterface $activityConfig,
        LoggerInterface $logger,
        private readonly Processor $processor,
        private readonly ActivityRepositoryInterface $activityRepository
    ) {
        parent::__construct($activityConfig, $logger);
    }

    protected function process(Observer $observer): void
    {
        $object = $observer->getEvent()->getObject();
        $entityId = $object->getId();
        $object->setCheckIfIsNew($this->isNewId($entityId));

        if ($this->processor->validate($object)
            && $this->processor->getEventConfig('module') !== ThemeConfig::MODULE_THEME_CONFIGURATION
        ) {
            $data = $this->activityRepository->getOldData($object);
            if (!$data) {
                // A key that is not database-assigned (e.g. an inventory source's source_code) is
                // already set before the first save. Without a stored row (there is none, or the
                // model has no registered factory), only a model that was itself loaded is an edit.
                if (!is_numeric($entityId)
                    && !$this->isNewId($entityId)
                    && $object->getOrigData($object->getIdFieldName()) !== $entityId
                ) {
                    $object->setCheckIfIsNew(true);
                }
                return;
            }
            foreach ($data->getData() as $key => $value) {
                $object->setOrigData($key, $value);
            }
        }
    }

    /**
     * Whether an entity ID marks an entity that has not been saved yet.
     *
     * A numeric ID is database-assigned, so 0 or none means new. A non-numeric ID (a string key
     * such as a source code) is never 0, and is decided in process()
     * against the stored or originally loaded data.
     *
     * @param mixed $entityId
     * @return bool
     */
    private function isNewId(mixed $entityId): bool
    {
        if ($entityId === null || $entityId === '') {
            return true;
        }

        return is_numeric($entityId) && (int)$entityId === 0;
    }
}
