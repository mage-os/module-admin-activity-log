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

/**
 * A saved model's orig-data methods, without AbstractModel's dependencies
 */
class OrigDataModel extends DataObject
{
    /**
     * @var array<string, mixed>
     */
    private array $origData = [];

    /**
     * @param string|null $key
     * @param mixed $data
     */
    public function setOrigData($key = null, $data = null): static
    {
        $this->origData[$key] = $data;
        return $this;
    }

    /**
     * @param string|null $key
     * @return mixed
     */
    public function getOrigData($key = null)
    {
        return $key === null ? $this->origData : ($this->origData[$key] ?? null);
    }

    public function getIdFieldName(): string
    {
        return 'id';
    }
}
