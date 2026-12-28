<?php
declare(strict_types=1);

// Loaded only in the isolated analytics request test.
namespace Magento\Framework\App\Action {
    if (!interface_exists(HttpPostActionInterface::class, false)) {
        interface HttpPostActionInterface
        {
            public function execute();
        }
    }
}

namespace Magento\Framework\Data\Form\FormKey {
    class Validator
    {
        public function validate($request): bool
        {
            return $request->getParam('form_key') === 'valid';
        }
    }
}

namespace Magento\Checkout\Model {
    class Session extends \Magento\Framework\Model\AbstractModel
    {
        public function unsetData($key)
        {
            unset($this->_data[$key]);
        }
    }
}

namespace Magento\Framework\Event {
    interface ObserverInterface
    {
        public function execute(Observer $observer);
    }

    class Observer extends \Magento\Framework\Model\AbstractModel {}
}
