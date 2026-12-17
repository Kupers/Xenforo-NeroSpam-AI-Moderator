<?php

namespace Kuper\NeroSpam\Admin\View;

use XF\Mvc\View;

class LlmResult extends View
{
    public function renderJson()
    {
        return $this->params;
    }
}