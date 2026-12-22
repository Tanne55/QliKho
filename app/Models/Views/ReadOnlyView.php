<?php

namespace App\Models\Views;

use LogicException;

/**
 * Model trỏ vào view: chặn ghi.
 */
trait ReadOnlyView
{
    public function save(array $options = [])
    {
        throw new LogicException("{$this->getTable()} chỉ đọc");
    }

    public function delete()
    {
        throw new LogicException("{$this->getTable()} chỉ đọc");
    }
}
