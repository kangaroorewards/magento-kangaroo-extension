<?php
/**
 * Minimal stand-ins for the Magento framework classes the module touches, so the unit tests run
 * without a Magento installation. Each stub is only declared when the real class is not available.
 */

namespace Magento\Framework\Component {
    if (!class_exists(ComponentRegistrar::class)) {
        class ComponentRegistrar
        {
            const MODULE = 'module';

            public static function register($type, $componentName, $path)
            {
            }
        }
    }
}

namespace Magento\Framework {
    if (!class_exists(DataObject::class)) {
        class DataObject
        {
            protected $_data = [];
            protected $_origData = [];

            public function __construct(array $data = [])
            {
                $this->_data = $data;
            }

            public function getData($key = null)
            {
                return $key === null ? $this->_data : (isset($this->_data[$key]) ? $this->_data[$key] : null);
            }

            public function setData($key, $value = null)
            {
                $this->_data[$key] = $value;
                return $this;
            }

            public function getOrigData($key = null)
            {
                return $key === null ? $this->_origData : (isset($this->_origData[$key]) ? $this->_origData[$key] : null);
            }

            public function setOrigData(array $data)
            {
                $this->_origData = $data;
                return $this;
            }

            public function __call($method, $args)
            {
                $key = strtolower(preg_replace('/(.)([A-Z])/', '$1_$2', substr($method, 3)));
                switch (substr($method, 0, 3)) {
                    case 'get':
                        return $this->getData($key);
                    case 'set':
                        return $this->setData($key, isset($args[0]) ? $args[0] : null);
                }
                throw new \BadMethodCallException('Invalid method ' . $method);
            }
        }
    }
}

namespace Magento\Framework\Event {
    if (!interface_exists(ObserverInterface::class)) {
        interface ObserverInterface
        {
            public function execute(Observer $observer);
        }
    }
    if (!class_exists(Event::class)) {
        class Event extends \Magento\Framework\DataObject
        {
        }
    }
    if (!class_exists(Observer::class)) {
        class Observer extends \Magento\Framework\DataObject
        {
        }
    }
}

namespace Magento\Framework\App {
    if (!interface_exists(CacheInterface::class)) {
        interface CacheInterface
        {
            public function getFrontend();

            public function load($identifier);

            public function save($data, $identifier, $tags = [], $lifeTime = null);

            public function remove($identifier);

            public function clean($tags = []);
        }
    }
    if (!class_exists(State::class)) {
        class State
        {
            /** @var string|null */
            private $areaCode;

            /**
             * @param string|null $areaCode
             */
            public function __construct($areaCode = null)
            {
                $this->areaCode = $areaCode;
            }

            public function getAreaCode()
            {
                if ($this->areaCode === null) {
                    throw new \Magento\Framework\Exception\LocalizedException(__('Area code is not set'));
                }

                return $this->areaCode;
            }
        }
    }
}

namespace Magento\Framework\Exception {
    if (!class_exists(InputException::class)) {
        class InputException extends \Exception
        {
        }
    }
    if (!class_exists(LocalizedException::class)) {
        class LocalizedException extends \Exception
        {
        }
    }
}

namespace Magento\Store\Model {
    if (!interface_exists(StoreManagerInterface::class)) {
        interface StoreManagerInterface
        {
            public function getStore($storeId = null);

            public function getWebsite($websiteId = null);

            public function getDefaultStoreView();
        }
    }
}

namespace {
    if (!function_exists('__')) {
        function __($text, ...$args)
        {
            foreach ($args as $index => $arg) {
                $text = str_replace('%' . ($index + 1), (string)$arg, $text);
            }
            return $text;
        }
    }
}
