<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Annotation;

use Crastlin\LaravelAnnotation\Annotation\Attributes\Autowired;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Env;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Inject;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Input;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Qualifier;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Service;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Value;
use Crastlin\LaravelAnnotation\Utils\Sync;
use Crastlin\LaravelAnnotation\Enum\InjectionEnum;

/**
 * @package Inject
 * @author crastlin@163.com
 * @date 2024-03-10
 * Injecting objects by binding data
 * @example InjectionAnnotation::bind("data", $data);
 * @using #[Inject("data")]
 * Automatically create and bind the instance when the injected object is a class address
 * @using #[Inject(\App\Library\Utils\Test::class)]
 */
class InjectionAnnotation
{
    /**
     * @var array $attributes inject container
     */
    protected array $attributes = [];

    /**
     * When submitting an injection, the serial number is incremented automatically
     * @var int $setAttributeSerialNum
     */
    protected int $setAttributeSerialNum = 0;

    /**
     * 原子写文件：临时名用 uniqid，规避 ZTS 多线程共享 PID 的临时文件碰撞；
     * 先写临时文件再 rename，避免读者 require 到半截缓存（原 H7/M9）。
     */
    protected function atomicWrite(string $file, string $data): bool
    {
        $dir = dirname($file);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir))
            return false;
        $tmp = $dir . '/' . uniqid('tmp_', true) . '.tmp';
        if (file_put_contents($tmp, $data) === false) {
            is_file($tmp) && @unlink($tmp);
            return false;
        }
        if (!rename($tmp, $file)) {
            @unlink($tmp);
            return false;
        }
        return true;
    }

    /**
     * Normalize a reflected type for DI class resolution.
     * Named types use getName() so nullable class types do not keep a leading "?".
     * Union/intersection types are kept as-is via their string representation.
     */
    protected static function normalizeType(?\ReflectionType $type): string
    {
        if (is_null($type))
            return 'mixed';
        return $type instanceof \ReflectionNamedType ? $type->getName() : (string)$type;
    }

    /**
     * Update the serial number of the marked binding data
     * @return void
     */
    protected function incrAttributeSerialNum(): void
    {
        $this->setAttributeSerialNum++;
    }

    /**
     * Bind dependency injection data
     * @param string $name
     * @param mixed $value
     * @return void
     */
    function bind(string $name, mixed $value): void
    {
        $this->attributes[$name] = $value;
        $this->incrAttributeSerialNum();
    }


    /**
     * Set dependency injection data
     * @param string $name
     * @param mixed $value
     * @return void
     */
    function offsetSet(string $name, mixed $value): void
    {
        $this->bind($name, $value);
    }


    /**
     * set the already bound dependency injection data when it's array type
     * @param string $name
     * @param string $key
     * @param mixed $value
     * @return void
     */
    function hSet(string $name, string $key, mixed $value): void
    {
        $data = $this->take($name);
        if (!is_array($data))
            return;
        $data[$key] = $value;
        $this->attributes[$name] = $data;
        $this->incrAttributeSerialNum();
    }

    /**
     * Append the already bound dependency injection data
     * @param string $name
     * @param mixed $value
     * @return void
     */
    function append(string $name, mixed $value): void
    {
        $data = $this->take($name);
        if (!is_array($data))
            return;
        $this->attributes[$name][] = $value;
        $this->incrAttributeSerialNum();
    }

    /**
     * Bind data and refresh dependency injection
     * @param object $object
     * @param string $name
     * @param mixed $value
     * @return void
     */
    function bindAndRefresh(object $object, string $name, mixed $value): void
    {
        $this->bind($name, $value);
        $this->injectWithObject($object);
    }

    /**
     * Merge or overwrite the bound data
     * @param array $attributes
     * @param bool $recover
     * @return void
     */
    function into(array $attributes, bool $recover = false): void
    {
        $this->attributes = $recover ? $attributes : array_merge($this->attributes, $attributes);
        $this->incrAttributeSerialNum();
    }

    /**
     * Merge or overwrite all bound data
     * @param array $attributes
     * @param bool $recover
     * @return void
     */
    function bindAll(array $attributes, bool $recover = false): void
    {
        $this->into($attributes, $recover);
    }

    /**
     * get binding data
     * @param string $name
     * @return mixed
     */
    function take(string $name): mixed
    {
        return $this->attributes[$name] ?? null;
    }


    /**
     * get binding data assign key of value
     * @param string $name
     * @param string $key
     * @return mixed
     */
    function hGet(string $name, string $key): mixed
    {
        $data = $this->attributes[$name] ?? [];
        return $data[$key] ?? null;
    }

    /**
     * take the binding data in JSON format
     * @param string $name
     * @return string|null
     */
    function takeToJson(string $name): ?string
    {
        $data = $this->take($name);
        return is_array($data) ? json_encode($data, 256) : '{}';
    }

    /**
     * get binding data
     * @param string $name
     * @return mixed
     */
    function offsetGet(string $name): mixed
    {
        return $this->take($name);
    }


    /**
     * Retrieve all bound data
     * @return array|null
     */
    function takeAll(): ?array
    {
        return $this->attributes;
    }

    /**
     * Clear all bound data
     * @return void
     */
    function clearAll(): void
    {
        $this->attributes = [];
        $this->setAttributeSerialNum = 0;
    }

    /**
     * take all binding data in JSON format
     * @return string|null
     */
    function takeAllToJson(string $name): ?string
    {
        return json_encode($this->takeAll(), 256);
    }

    /**
     * unbind assign data
     * @param string $name
     * @return void
     */
    function unbind(string $name): void
    {
        if ($this->exists($name)) {
            unset($this->attributes[$name]);
            $this->incrAttributeSerialNum();
        }
    }

    /**
     * unbind assign data
     * @param string $name
     * @return void
     */
    function offsetUnset(string $name): void
    {
        $this->unbind($name);
    }

    /**
     * Check whether the bound data exists
     * @param string $name
     * @return bool
     */
    function exists(string $name): bool
    {
        return array_key_exists($name, $this->attributes);
    }

    /**
     * Check whether the bound data exists
     * @param string $name
     * @return bool
     */
    function offsetExists(string $name): bool
    {
        return $this->exists($name);
    }


    /**
     * Check whether the bound data exists
     * @param string $name
     * @param string $key
     * @return bool
     */
    function hExists(string $name, string $key): bool
    {
        $data = $this->take($name);
        return $data && array_key_exists($key, $data);
    }

    /**
     * get the data binding serial number
     * @return int
     */
    function getAttributeSerialNum(): int
    {
        return $this->setAttributeSerialNum;
    }

    /**
     * get a class-reflection object
     * @param string $class
     * @return \ReflectionClass|null
     * @throws \ReflectionException
     */
    function getReflectClass(string $class): ?\ReflectionClass
    {
        $field = "reflect.{$class}";
        $reflect = $this->exists($field) ? $this->take($field) : null;
        if ($reflect instanceof \ReflectionClass)
            return $reflect;
        $reflect = new \ReflectionClass($class);
        $this->bind("reflect.{$class}", $reflect);
        return $reflect;
    }

    /**
     * 获取注入信息缓存
     * @param \ReflectionClass $reflect
     * @return array
     */
    protected function getInjectInformation(\ReflectionClass $reflect): array
    {
        $conf = config('annotation');
        $rootPath = $conf && !empty($conf['annotation_path']) ? $conf['annotation_path'] : 'data/';
        $rootPath = base_path("{$rootPath}inject/");
        $class = $reflect->getName();
        // get current class file modify time
        $classFile = $reflect->getFileName();
        $subList = explode('\\', $class);
        $name = array_pop($subList);
        $path = $rootPath . join('/', $subList) . '/';
        $hasPath = is_dir($path);
        $file = $path . $name . '.php';
        $hasFile = $hasPath && is_file($file);
        $injectData = $hasFile ? require $file : [];

        $mtime = (string)filemtime($classFile) . ':' . md5_file($classFile);
        $basePath = base_path();
        // get parent class file modify time
        if (empty($injectData['parents']) || (!empty($injectData['mtime']) && str_contains($injectData['mtime'], '-99'))) {
            $injectData['parents'] = [];
            // repeat get parent class information
            $repeatGetParentClass = function (\ReflectionClass $reflect) use (&$repeatGetParentClass, &$injectData, $basePath) {
                $parentClass = $reflect->getParentClass();
                if ($parentClass) {
                    $class = $parentClass->getFileName();
                    if (empty($class))
                        return;
                    $injectData['parents'][] = [
                        'file' => str_replace($basePath, '', $parentClass->getFileName()),
                        'class' => $parentClass->getName(),
                    ];
                    if ($parentReflect = $parentClass->getParentClass())
                        $repeatGetParentClass($parentReflect);
                }
            };
            $repeatGetParentClass($reflect);
        }
        if (!empty($injectData['parents'])) {
            foreach ($injectData['parents'] as $parent) {
                $parentFile = "{$basePath}{$parent['file']}";
                if (is_file($parentFile) && $st = filemtime($parentFile))
                    $mtime .= sprintf('-%d:%s', $st, md5_file($parentFile));
                else {
                    $mtime .= '-99';
                }
            }
        }

        if (!$hasFile || empty($injectData['mtime']) || $injectData['mtime'] != $mtime) {
            $locker = null;
            try {
                if (!$hasPath)
                    mkdir($path, 0755, true);
                $annotations = $this->parseAnnotationByReflect($reflect);
                $injectData = array_merge($injectData, $annotations);
                $injectData['mtime'] = $mtime;
                $locker = Sync::create("sync_inject_cache:{$class}");
                if ($locker->lock()) {
                    // 原子写入，避免并发 worker 首次热更新时 require 到半截缓存（原 H7）。
                    $this->atomicWrite($file, "<?php\r\n/**\r\n  * @author crastlin@163.com\r\n  * @date 2024-06-12\r\n  * @remaek Bind data to dependency injection container using Injection::bind(name, value),\r\n  * @remark Implementing automatic dependency injection using annotation #[Inject] \r\n*/\r\nreturn " . var_export($injectData, true) . ";");
                    $locker->unlock();
                }
            } catch (\Throwable $exception) {
                $locker && $locker->unlock();
                throw $exception;
            }
        }
        return $injectData;
    }


    /**
     * Parse annotation by reflect docComment
     * @param \ReflectionClass $reflectionClass
     * @return array
     */
    protected function parseAnnotationByReflect(\ReflectionClass $reflectionClass): array
    {
        $targetList = [$reflectionClass->getProperties(), $reflectionClass->getMethods(\ReflectionMethod::IS_PUBLIC)];
        $maps = [];
        foreach ($targetList as $targetReflect) {
            foreach ($targetReflect as $target) {
                $key = $target instanceof \ReflectionProperty ? 'properties' : 'methods';
                if (!isset($maps[$key]))
                    $maps[$key] = [];
                $attribute = null;
                if ($key == 'methods') {
                    $attrs = $target->getAttributes(Autowired::class);
                    $attribute = $attrs[0] ?? null;
                } else {
                    foreach ($target->getAttributes() as $attr) {
                        $attrName = $attr->getName();
                        if (in_array($attrName, [Value::class, Env::class, Inject::class, Autowired::class])) {
                            $attribute = $attr;
                            break;
                        }
                        if (str_starts_with($attrName, __NAMESPACE__ . '\\Attributes\\Input')) {
                            $attribute = $attr;
                            break;
                        }
                    }
                }
                if (!$attribute)
                    continue;
                $qualifier = null;
                if ($attribute->getName() == Autowired::class) {
                    $qualifierAttr = $target->getAttributes(Qualifier::class);
                    if (!empty($qualifierAttr[0])) {
                        $qualifierInstance = $qualifierAttr[0]->newInstance();
                        $qualifier = $qualifierInstance->implName ?? '';
                    }
                }
                $typeof = null;
                $allowNull = false;
                if ($key == 'properties') {
                    if (!isset($maps['public_properties']))
                        $maps['public_properties'] = [];
                    if ($target->isPublic())
                        $maps['public_properties'][] = $target->getName();
                    $propertyType = $target->getType();
                    $typeof = self::normalizeType($propertyType);
                    $allowNull = !$propertyType || $propertyType->allowsNull();
//                    $typeof = $propertyType instanceof \ReflectionNamedType && !$propertyType->isBuiltin() ? $propertyType->getName() : null;
                }

                $map = new \stdClass();
                $map->target = $target->getName();
                $map->annotation = $attribute->getName();
                $attr = $attribute->newInstance();
                $map->name = $attr->name ?? '';
                $map->allowsNull = $allowNull;
                $map->parameters = $attr->parameters ?? [];
                if ($attribute->getName() == Input\All::class)
                    $map->keys = $attr->keys ?? [];
                $map->typeof = $typeof ?? 'mixed';
                $map->qualifier = $qualifier ?: '';
                $maps[$key][] = $map;
            }
        }
        return $maps;
    }


    /**
     * Implement interface dependency injection proxy mode
     * @param \ReflectionClass $reflectionClass
     * @return mixed|null
     */
    protected function searchImplementClass(\ReflectionClass $reflectionClass, \stdClass $property): ?object
    {
        $interfaceClass = $reflectionClass->getName();
        $implementClass = '';
        $implementClassName = '';
        $implementClassFile = '';
        $config = [];
        $path = '';
        $ref = null;
        $ds = DIRECTORY_SEPARATOR;
        if (!empty($property->qualifier) && str_contains($property->qualifier, '\\')) {
            if (!class_exists($property->qualifier))
                throw new AnnotationException("Qualifier Class {$property->qualifier} is not exists", 500);

            $ref = $this->getReflectClass($property->qualifier);
            if ($ref->getAttributes(Service::class)) {
                $implementClass = $property->qualifier;
                $pathSplitList = explode('\\', $property->qualifier);
                $implementClassName = array_pop($pathSplitList);
                $implementClassFile = $ref->getFileName();
            }
        } else {
            $path = Annotation::getAnnotationPath('proxies', $config);

            $interfacePathList = explode('\\', $interfaceClass);
            $fe = array_pop($interfacePathList);
            $ff = join('_', $interfacePathList);
            $proxyMapFile = "{$path}{$ds}maps{$ds}{$ff}_{$fe}.php";
            $implementCache = is_file($proxyMapFile) ? require $proxyMapFile : [];
            $ref = null;
            if (!empty($implementCache['implementClass'])) {
                $ref = $this->getReflectClass($implementCache['implementClass']);
                if ($ref->getAttributes(Service::class)) {
                    $implementClassFile = $ref->getFileName();
                    if (!empty($implementCache['mtime']) && $implementCache['mtime'] >= filemtime($implementClassFile)) {
                        $implementClass = $implementCache['implementClass'];
                        $pathSplitList = explode('\\', $implementCache['implementClass']);
                        $implementClassName = array_pop($pathSplitList);
                    }
                }
            }

            if (empty($implementClass)) {
                $injectConfig = $config['inject'] ?? [];
                $scanImplPath = $injectConfig['impl_path'] ?? 'Impl';
                $namespace = join('\\', $interfacePathList);
                $ps = explode($ds, $reflectionClass->getFileName());
                array_pop($ps);
                $implPath = join($ds, $ps) . $ds . $scanImplPath;
                if (!is_dir($implPath))
                    return null;

                $scanList = scandir($implPath);
                foreach ($scanList as $file) {
                    if (empty($file) || $file == '.' || $file == '..')
                        continue;
                    if (!empty($property->qualifier) && $file != $property->qualifier)
                        continue;
                    $classFile = "{$implPath}{$ds}{$file}";
                    if (!is_file($classFile))
                        continue;
                    if (!str_ends_with($file, '.php'))
                        continue;
                    $fileName = substr($file, 0, strpos($file, '.php'));
                    $class = "{$namespace}\\{$scanImplPath}\\" . $fileName;
                    if (!class_exists($class))
                        continue;
                    $ref = $this->getReflectClass($class);
                    if ($ref->implementsInterface($interfaceClass) && $ref->getAttributes(Service::class)) {
                        $implementClass = $class;
                        $implementClassName = $fileName;
                        $implementClassFile = $classFile;
                        try {
                            $locker = Sync::create("sync_save_inject_cache:{$implementClass}");
                            if ($locker->lock()) {
                                $implementCache = [
                                    'implementClass' => $implementClass,
                                    'mtime' => filemtime($implementClassFile),
                                ];
                                // 用 uniqid 临时名原子写入，规避 ZTS 多线程共享 PID 碰撞（原 M9）。
                                $this->atomicWrite($proxyMapFile, "<?php\r\nreturn " . var_export($implementCache, true) . ';');
                                $locker->unlock();
                            }
                        } catch (\Throwable $exception) {

                        }
                        break;
                    }
                }
            }
        }

        if (!$implementClass)
            return null;

        $path = $path ?: Annotation::getAnnotationPath('proxies', $config);
        $mtime = filemtime($implementClassFile);
        $path .= "{$ds}implements";
        if (!is_dir($path))
            mkdir($path, 0755, true);
        $proxyFile = "{$path}{$ds}{$implementClassName}.php";
        $hasFile = is_file($proxyFile);

        if ($hasFile && filemtime($proxyFile) >= $mtime) {
            $object = require $proxyFile;
            if ($object instanceof $interfaceClass)
                return $object;
        }

        $locker = Sync::create("build_proxy_inject:{$implementClass}");
        if (!$locker->lock()) {
            if ($constructor = $ref->getConstructor()) {
                $injectParams = [];
                Annotation::handleInvokeAnnotation($implementClass, $constructor, [], $injectParams, true, true);
                $object = new $implementClass(...$injectParams);
            } else {
                $object = new $implementClass();
            }
            $this->injectWithObject($object, $ref);
            return $object;
        }

        // 持锁期间的所有构建步骤纳入 try/finally，确保 require 等异常路径也能解锁（原 M8）。
        try {
        if ($hasFile)
            @unlink($proxyFile);

        // make a proxy class extend implement file
        $methods = $reflectionClass->getMethods();
        $methodContent = '';
        $getInstanceVar = '$this->getInstance()';
        foreach ($methods as $method) {
            $parameters = $method->getParameters();
            $parameterContentList = [];
            $putParametersContentList = [];
            foreach ($parameters as $parameter) {
                // Obtain the parameter type (string cast keeps ?mixed / union types valid)
                $typeString = $parameter->hasType() ? (string)$parameter->getType() . ' ' : '';
                // Get whether the parameter is a reference
                $reference = $parameter->isPassedByReference() ? '&' : '';
                // Keep variadic signatures and forwarding consistent
                $variadic = $parameter->isVariadic() ? '...' : '';
                // assembly parameters
                $baseParameter = '$' . $parameter->getName();
                $parameterContent = $typeString . $reference . $variadic . $baseParameter;
                $putParametersContent = $variadic . $baseParameter;
                if ($parameter->isDefaultValueAvailable()) {
                    $value = $parameter->getDefaultValue();
                    $parameterContent .= ' = ' . var_export($value, true);
                }
                $parameterContentList[] = $parameterContent;
                $putParametersContentList[] = $putParametersContent;
            }
            $parameterContent = join(', ', $parameterContentList);
            $methodName = $method->getName();
            // Get return type (string cast keeps ?mixed / union types valid)
            $returnType = $method->hasReturnType() ? ' : ' . (string)$method->getReturnType() : '';
            // Generate invoke call parameters
            $putParametersContent = !empty($putParametersContentList) ? ', ' . join(', ', $putParametersContentList) : '';
            // Generate anonymous proxy method
            $methodContent .= "function {$methodName}({$parameterContent}){$returnType}\r\n{\r\n  return {$getInstanceVar}('{$methodName}'{$putParametersContent});\r\n}\r\n";
        }
        $implementClassVar = '$implementClass';
        $implementInstanceVar = '$implementInstance';
        $reflectClassVar = '$reflectClass';
        $thisImplementInstance = '$this->implementInstance';
        $method = '$method';
        $arguments = '$arguments';
        $fullImplementClass = '\\' . ltrim($implementClass, '\\');
        $proxyFileContent = <<<php
<?php
use Crastlin\LaravelAnnotation\Facades\Injection;
use Crastlin\LaravelAnnotation\Annotation\Annotation;
 return new class implements \\{$interfaceClass} {
protected string {$implementClassVar} = '{$implementClass}';
protected $fullImplementClass {$implementInstanceVar};
protected ?\\ReflectionClass {$reflectClassVar};

protected function getInstance(): $fullImplementClass
{
if(isset($thisImplementInstance))
 return $thisImplementInstance;
// inject constructor
// Get constructor line parameter injection
        \$implementInjectParams = [];
        \$this->reflectClass = \$this->reflectClass ?? Injection::getReflectClass(\$this->implementClass);
        if (\$constructor = \$this->reflectClass->getConstructor())
           Annotation::handleInvokeAnnotation(\$this->implementClass, \$constructor, [], \$implementInjectParams, true, true);
$thisImplementInstance = new $fullImplementClass(...\$implementInjectParams);

Injection::injectWithObject($thisImplementInstance, \$this->reflectClass);
return $thisImplementInstance;
}
{$methodContent}
function __call(string {$method}, array {$arguments})
{
   return $getInstanceVar({$method}, ...{$arguments});
}
};
php;

        // 原子写入代理文件（uniqid 临时名），避免半截文件被 require（原 H7/M9）。
        if (!$this->atomicWrite($proxyFile, $proxyFileContent)) {
            throw new \RuntimeException("Unable to write injection proxy file: {$proxyFile}");
        }
        $object = require $proxyFile;
        return $object;
        } finally {
            $locker->unlock();
        }
    }


    /**
     * Obtain injection values based on type
     * @param string $class
     * @param \stdClass $property
     * @return mixed
     * @throws \Throwable
     */
    function getInjectTypeofValue(string $class, \stdClass $property): mixed
    {
        if (!empty($property->annotation) && (in_array($property->annotation, [Value::class, Env::class]) || str_starts_with($property->annotation, __NAMESPACE__ . '\\Attributes\\Input'))) {
            switch ($property->annotation) {
                case Value::class:
                    $value = config("{$property->name}");
                    break;
                case Env::class:
                    $value = env("{$property->name}");
                    if (is_null($value)) {
                        $key = strtolower(str_replace('_', '.', $property->name));
                        $value = config("app.{$key}") ?? config($key);
                    }
                    break;
                case Input::class:
                    $value = request()?->input($property->name);
                    break;
                case Input\All::class:
                    $value = request()->all($property->keys ?? []);
                    break;
                case Input\Collect::class:
                    $value = request()->collect($property->name ?? null);
                    break;
                case Input\Get::class:
                    $value = request()->get($property->name);
                    break;
                case Input\Post::class:
                    $value = request()->post($property->name);
                    break;
                case Input\Header::class:
                    $value = request()->header($property->name);
                    break;
                case Input\Query::class:
                    $value = request()->query($property->name);
                    break;
                case Input\Json::class:
                    $value = request()->json($property->name);
                    break;
            }
            return $value ?? '';
        }
        $injectClass = '';
        if (empty($property->name) && !empty($property->typeof) && str_contains($property->typeof, '\\'))
            $injectClass = $property->typeof;
        elseif (!empty($property->name) && str_contains($property->name, '\\'))
            $injectClass = $property->name;

        if (!empty($injectClass) && (class_exists($injectClass) || interface_exists($injectClass))) {
            $bindName = $injectClass;
            if (!empty($property->qualifier))
                $bindName .= ":{$property->qualifier}";
            if (!$this->exists($bindName)) {
                // search a class when it implements interface
                $ref = $this->getReflectClass($injectClass);
                // create proxy class for inject
                if ($ref->isInterface()) {
                    $value = $this->searchImplementClass($ref, $property);
                    $this->bind($bindName, $value);
                } else {
                    if (!$ref->isInstantiable())
                        throw new AnnotationException("Class {$class} <- {$injectClass} is cannot be initialized");

                    $constructor = $ref->getConstructor();
                    $property->parameters = $property->parameters ?? [];
                    if ($constructor)
                        Annotation::handleInvokeAnnotation($class, $constructor, [], $property->parameters, true, true);
                    $value = $ref->newInstance(...$property->parameters);
                    $this->injectWithObject($value);
                    $this->bind($bindName, $value);
                }
            } else {
                $value = $this->take($bindName);
            }
        } else {
            $bindName = !empty($property->name) ? $property->name : $property->target;
            if (isset($property->defaultValue))
                $default = $property->defaultValue;
            else {
                $default = match ($property->typeof) {
                    "string" => '',
                    "int", "float" => 0,
                    "array" => [],
                    "bool" => false,
                    default => null,
                };
            }
            if ($this->exists($bindName)) {
                $value = $this->take($bindName);
            } else {
                $value = request()->input($bindName, $default);
            }
        }
        return $value;
    }


    function takeByParameter(\ReflectionParameter $parameter, object $annotation, string $action)
    {
        $parameterType = $parameter->getType();
        $std = new \stdClass();
        $std->target = $parameter->getName();
        $std->annotation = $annotation->annotation ?? '';
        $std->name = !empty($annotation->name) ? $annotation->name : '';
        $std->keys = $annotation->keys ?? [];
        $std->parameters = !empty($annotation->parameters) ? $annotation->parameters : [];
        $std->typeof = self::normalizeType($parameterType);
        if ($parameter->isDefaultValueAvailable())
            $std->defaultValue = $parameter->getDefaultValue();
        return $this->getInjectTypeofValue($action, $std);
    }

    /**
     * Automatic dependency injection of properties and methods for specified class instances
     * @param string $class
     * @param $object
     * @return void
     * @throws \ReflectionException
     * @throws \Throwable
     */
    function autoInject(string $class, &$object = null, ?\ReflectionClass $reflect = null, InjectionEnum $injectType = InjectionEnum::ALL): void
    {
        if (!$reflect) {
            $reflect = $this->getReflectClass($class);
        }
        if ($reflect->isAnonymous())
            throw new AnnotationException("Anonymous class: {$reflect->getName()} currently do not support dependency injection");
        $object = $object ?: $reflect->newInstance();
        $propertySetMethodType = method_exists($object, 'setProperty') ? 'setProperty' : (method_exists($object, '__set') ? 'set' : '');

        $propertiesCache = $this->getInjectInformation($reflect);

        // inject all properties
        if (in_array($injectType, [InjectionEnum::PROPERTY, InjectionEnum::ALL]) && !empty($propertiesCache['properties'])) {
            foreach ($propertiesCache['properties'] as $property) {
                $propertyName = $property->target;
                $value = $this->getInjectTypeofValue($class, $property);
                $propertySetter = 'set' . ucfirst($propertyName);
                // gettype() 返回 integer/double/boolean，而反射类型名是 int/float/bool；
                // 统一归一化后再比较与转换，避免正确类型的值被错误清零（原 M2）。
                $valueTypeOf = gettype($value);
                $typeAlias = ['integer' => 'int', 'double' => 'float', 'boolean' => 'bool', 'NULL' => 'null'];
                $valueTypeOf = $typeAlias[$valueTypeOf] ?? $valueTypeOf;
                $conf = config('annotation.inject');
                $needChangeType = !empty($conf['auto_conversion_type']);

                if (($needChangeType && $valueTypeOf != $property->typeof) || (is_null($value) && empty($property->allowsNull))) {
                    switch ($property->typeof) {
                        case 'string':
                            $value = in_array($valueTypeOf, ['int', 'float']) ? strval($value) : '';
                            break;
                        case 'int':
                            $value = in_array($valueTypeOf, ['string', 'float', 'bool']) ? intval($value) : 0;
                            break;
                        case 'float':
                            $value = in_array($valueTypeOf, ['string', 'int', 'bool']) ? floatval($value) : 0.0;
                            break;
                        case 'bool':
                            $value = in_array($valueTypeOf, ['string', 'int', 'bool']) ? true : false;
                            break;
                        case 'array':
                            $value = is_array($value) ? $value : [];
                            break;
                    }
                }
                if ($propertySetMethodType) {
                    switch ($propertySetMethodType) {
                        // using setProperty action
                        case 'setProperty':
                            $object->setProperty($propertyName, $value);
                            break;
                        // using __set magic action
                        case 'set':
                            $object->{$propertyName} = $value;
                            break;
                    }
                } else {
                    switch (true) {
                        // when permission of property is public
                        case !empty($propertiesCache['public_properties']) && in_array($propertyName, $propertiesCache['public_properties'], true):
                            $object->{$propertyName} = $value;
                            break;
                        // using setter action
                        case method_exists($object, $propertySetter):
                            $object->{$propertySetter}($value);
                            break;
                        default:
                            throw new \Exception("Class {$class} property::{$propertyName} dependency injection must be configured with non private or defined with methods __ set or setProperty");
                    }
                }
            }
        }

        // inject all methods
        if (in_array($injectType, [InjectionEnum::METHOD, InjectionEnum::ALL]) && !empty($propertiesCache['methods'])) {
            foreach ($propertiesCache['methods'] as $method) {
                $ref = $reflect->getMethod($method->target);
                $arguments = [];
                Annotation::handleInvokeAnnotation($class, $ref, [], $arguments, true, true);
                call_user_func_array([$object, $method->target], $arguments);
            }
        }
    }

    // inject by object
    function injectWithObject($object, ?\ReflectionClass $reflectionClass = null, InjectionEnum $injectType = InjectionEnum::ALL): void
    {
        $this->autoInject(get_class($object), $object, $reflectionClass, $injectType);
    }

    // inject by class namesapce
    function injectWithClass(string $class, InjectionEnum $injectType = InjectionEnum::ALL, bool $ignoreNotExists = false)
    {
        if (!class_exists($class)) {
            if ($ignoreNotExists)
                return null;
            throw new \Exception("Class {$class} is not exists");
        }
        $object = null;
        $this->autoInject($class, $object, null, $injectType);
        return $object;
    }

}
