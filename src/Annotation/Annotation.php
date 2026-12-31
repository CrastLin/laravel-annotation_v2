<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Annotation;

use Crastlin\LaravelAnnotation\Annotation\Attributes\Autowired;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Controller;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Inject;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\ApiResourceMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\ResourceMapping;
use Crastlin\LaravelAnnotation\Extra\ResponseCode;
use Crastlin\LaravelAnnotation\Facades\Injection;
use Crastlin\LaravelAnnotation\Utils\TurnBack;
use Illuminate\Console\Command;
use ReflectionClass;

/**
 * Annotation extension base class
 * @Author crastlin@163.com
 * @date 2024-1-8
 *
 * @description Used to implement multi class annotation functionality and achieve agile development
 * @description Annotations include routing, middleware, routing groups, permission menu nodes, dependency injection, data validation, etc
 */
abstract class Annotation implements Annotator
{
    protected ReflectionClass $reflectClass;

    protected array $config;

    protected string $filePath;

    protected string $basePath;

    protected ?Command $command;


    public function __construct(string $class = '', ?array $config = [])
    {
        if (!empty($class)) {
            if (!class_exists($class))
                throw new AnnotationException("Class: {$class} is not exists");
            $this->reflectClass = new ReflectionClass($class);
        }
        $this->setConfig($config);
    }

    function setReflectClass(ReflectionClass $reflectionClass): static
    {
        $this->reflectClass = $reflectionClass;
        return $this;
    }

    function setConfig(array $config): static
    {
        $this->config = $config;
        $this->filePath = base_path(!empty($config['annotation_path']) ? trim($config['annotation_path'], '/') . '/' : 'data/');
        $parseClassStrList = explode('\\', static::class);
        $parseClass = array_pop($parseClassStrList);
        $this->basePath = $this->filePath . self::humpToUnderline(substr($parseClass, 0, -10)) . 's/';
        $this->init();
        return $this;
    }

    function setCommand(?Command $command = null): static
    {
        $this->command = $command;
        return $this;
    }

    protected function init(): void
    {
    }

    static function humpToUnderline(string $string, ?bool $toUpper = false): string
    {
        $string = preg_replace('/(?<=[a-z0-9])([A-Z])/', '_${1}', $string);
        return $toUpper ? strtoupper($string) : strtolower($string);
    }

    protected function getController($leftSuffix = 'Controller'): array
    {
        $ctClass = explode('\\', $this->reflectClass->getName());
        $controller = array_pop($ctClass);
        $ct = $controller == 'Controller' ? $controller : (str_ends_with($controller, $leftSuffix) ? substr($controller, 0, -strlen($leftSuffix)) : $controller);
        return [$controller, $ct];
    }


    static function getAnnotationPath(string $basePath = 'routes', ?array &$config = []): string
    {
        $config = $config ?: config('annotation');
        $filePath = !empty($config['annotation_path']) ? rtrim($config['annotation_path'], '/') : 'data';
        return base_path($filePath . '/' . ltrim($basePath, '/'));
    }

    static function getAnnotationCache(string $fileName, string $basePath = 'routes', ?array &$config = []): ?array
    {
        $routeBasePath = self::getAnnotationPath($basePath, $config);
        $file = "{$routeBasePath}/{$fileName}.php";
        return is_file($file) ? require $file : null;
    }

    static function handleInvokeAnnotation(string $class, \ReflectionMethod $method, ?array $data, ?array &$arguments = [], bool $onlyRunParameters = false, bool $isOnlyInjectMode = false, ?callable $businessCallback = null, ?array $namedParameters = null): TurnBack
    {
        $interceptorAnnotation = null;
        $interceptor = new InterceptorAnnotation();
        $methodName = $method->getName();
        $action = "{$class}@{$methodName}";
        $map = new \stdClass();
        $map->module = 'general_locker';
        $map->controller = str_replace('\\', ':', $class);
        $map->action = $methodName;
        if (!$isOnlyInjectMode)
            InterceptorAnnotation::matchInterceptors($method, $interceptorAnnotation, $map);

        // Route parameters take precedence over request input for argument resolution and method validation.
        $datum = ($namedParameters ?? []) + (is_array($data) ? $data : []);
        $isRouteMode = $namedParameters !== null;
        $objPool = [];
        foreach ($arguments as $key => $val) {
            if (is_int($key) && is_object($val))
                $objPool[] = $val;
        }
        $usedObj = [];
        $usedRouteKeys = [];

        $parameters = $method->getParameters();
        $paramNames = array_map(static fn($p) => $p->getName(), $parameters);
        $paramCount = count($parameters);
        $lastIsVariadic = $paramCount > 0 && $parameters[$paramCount - 1]->isVariadic();
        // Preserve extra positional / unknown named arguments passed by callers (baseline spread them through).
        $tail = [];
        if (!$isRouteMode && !$lastIsVariadic) {
            foreach ($arguments as $key => $val) {
                if ((is_int($key) && $key >= $paramCount) || (!is_int($key) && !in_array($key, $paramNames, true)))
                    $tail[$key] = $val;
            }
        }
        $hasParameterValidation = !empty($interceptorAnnotation->parameterValidation);
        $resolved = [];
        foreach ($parameters as $k => $parameter) {
            $name = $parameter->getName();
            $type = $parameter->getType() instanceof \ReflectionNamedType && !$parameter->getType()->isBuiltin() ? $parameter->getType()->getName() : null;
            if ($parameter->isVariadic()) {
                // Variadic parameters keep baseline spread semantics: remaining positional / route values fill them.
                if ($isRouteMode) {
                    foreach (($namedParameters ?? []) as $rk => $rv) {
                        if (!isset($usedRouteKeys[$rk])) {
                            $usedRouteKeys[$rk] = true;
                            $resolved[] = $rv;
                        }
                    }
                } else {
                    foreach (array_slice($arguments, $k, null, true) as $val)
                        $resolved[] = $val;
                }
                continue;
            }
            // Parameter value: named route/input data -> named/positional caller value -> matching injected object.
            $argument = $isRouteMode
                ? ($datum[$name] ?? null)
                : (array_key_exists($name, $arguments) ? $arguments[$name] : ($arguments[$k] ?? ($datum[$name] ?? null)));
            if (isset($namedParameters) && array_key_exists($name, $namedParameters))
                $usedRouteKeys[$name] = true;
            // Positional fallback for unconsumed route placeholders whose name differs from the parameter (e.g. /{re} -> $id).
            if ($argument === null && $isRouteMode && $type === null) {
                foreach (($namedParameters ?? []) as $rk => $rv) {
                    if (!isset($usedRouteKeys[$rk])) {
                        $argument = $rv;
                        $usedRouteKeys[$rk] = true;
                        break;
                    }
                }
            }
            if ($type !== null && (!is_object($argument) || !($argument instanceof $type))) {
                foreach ($objPool as $oi => $obj) {
                    if (empty($usedObj[$oi]) && $obj instanceof $type) {
                        $argument = $obj;
                        $usedObj[$oi] = true;
                        break;
                    }
                }
                // Never pass a scalar/array to a class-typed parameter: fall back to default value or container.
                if (!is_object($argument) || !($argument instanceof $type))
                    $argument = null;
            }

            // Parameter dependency injection (original inline loop preserved).
            $attributes = $parameter->getAttributes();
            try {
                $hasDefaultValue = $parameter->isDefaultValueAvailable();
                $defaultValue = $hasDefaultValue ? $parameter->getDefaultValue() : null;
                if (is_null($argument) || ($hasDefaultValue && $argument == $defaultValue)) {
                    $injectAnnotation = null;
                    foreach ($attributes as $attribute) {
                        $an = $attribute->getName();
                        if ($an == Autowired::class) {
                            $injectAnnotation = new \stdClass();
                            $injectAnnotation->annotation = Autowired::class;
                        } elseif ($an == Inject::class) {
                            $injectAnnotation = $attribute->newInstance();
                        } elseif ($an == Attributes\Value::class || $an == Attributes\Env::class || str_starts_with($an, __NAMESPACE__ . '\\Attributes\\Input')) {
                            $args = $attribute->getArguments();
                            $injectAnnotation = new \stdClass();
                            $injectAnnotation->annotation = $an;
                            $injectAnnotation->name = $args['name'] ?? ($args[0] ?? '');
                            $injectAnnotation->keys = $args['keys'] ?? ($args[0] ?? []);
                        }
                        if (!$injectAnnotation)
                            continue;
                        $argument = Injection::takeByParameter($parameter, $injectAnnotation, $action);
                        break;
                    }
                }
            } catch (\Throwable $throwable) {
                // Keep declared default value on injection failure.
            }

            if ($argument === null) {
                if ($hasDefaultValue)
                    $argument = $defaultValue;
                elseif ($type !== null)
                    $argument = app($type);
            }
            // Coerce builtin scalar values (e.g. route/input string '3' -> int 3) for strict_types call sites.
            if ($parameter->getType() instanceof \ReflectionNamedType && $parameter->getType()->isBuiltin() && $argument !== null) {
                $argument = match ($parameter->getType()->getName()) {
                    'int' => is_numeric($argument) || is_bool($argument) ? (int)$argument : $argument,
                    'float' => is_numeric($argument) || is_bool($argument) ? (float)$argument : $argument,
                    'bool' => is_bool($argument) ? $argument : (filter_var($argument, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $argument),
                    'string' => is_scalar($argument) ? (string)$argument : $argument,
                    default => $argument,
                };
            }
            $resolved[$k] = $argument;
            $datum[$name] = $argument;

            if (!$isOnlyInjectMode) {
                // Execute the current method parameter annotation validator (preserve outer parameter key for arrays).
                $validationList = $hasParameterValidation && !empty($interceptorAnnotation->parameterValidation[$name]) ? $interceptorAnnotation->parameterValidation[$name] : [];
                if (!empty($validationList)) {
                    $validationData = [$name => $argument];
                    foreach ($validationList as $v) {
                        if (!empty($v->field) && !str_contains((string)$v->field, '*'))
                            $validationData[$v->field] = $argument;
                    }
                    if ($errText = $interceptor->runValidation($validationList, $validationData))
                        return TurnBack::intoResult(ResponseCode::PARAMETER_ERROR, $errText);
                }
            }
        }
        $arguments = array_merge(array_values($resolved), $tail);

        // Run method-level validation and acquire lock around the business callback (validation of params already done above).
        if (!$onlyRunParameters) {
            $turnBack = $interceptor->handle($action, $datum, $businessCallback, $interceptorAnnotation);
            if (!in_array($turnBack->code, [ResponseCode::PASSED, ResponseCode::SUCCESS]))
                return $turnBack;
        }

        return TurnBack::intoResult(ResponseCode::SUCCESS, 'success');
    }

    /**
     * builder from annotation
     * @param mixed $parameters
     * @return array
     */
    abstract protected function analysis(mixed ...$parameters): array;


    /**
     * console message by command
     * @param string $msg
     * @param string $flag
     * @return void
     */
    protected function console(string $msg, string $flag = ''): void
    {
        if ($this->command && in_array($flag, ['info', 'warn', 'error']))
            call_user_func_array([$this->command, $flag], [$msg]);
    }


    /**
     * scan all appoint modules directories
     * @param callable|array<string|object> $parseGenerator
     * @param array|null $config
     * @return array
     * @throws \Throwable
     */
    static function scanAnnotation(callable|array $parseGenerator, ?array $config = null, ?Command $command = null): array
    {
        $config = $config ?: config('annotation');
        $basePath = !empty($config['route']['path']) ? $config['route']['path'] : 'app/Http/Controllers';
        $appointModules = !empty($config['route']['modules']) ? $config['route']['modules'] : ['*'];
        $baseNamespace = !empty($config['route']['namespace']) ? $config['route']['namespace'] : 'App\\Http\\Controllers';
        $analysisResult = [];
        $modules = [];
        $repeatScan = function (string $scanPath, string $namespace, string $rootPath = '') use (&$repeatScan, &$appointModules, &$parseGenerator, &$config, &$analysisResult, $command, &$modules): void {
            $scanControllerList = scandir($scanPath);
            foreach ($scanControllerList as $scanController) {
                if (empty($scanController) || $scanController == '.' || $scanController == '..')
                    continue;
                $file = "{$scanPath}/{$scanController}";

                // When it is currently a directory, recursively scan
                if (is_dir($file)) {
                    $nextNamespace = "{$namespace}\\{$scanController}";
                    if (in_array('*', $appointModules) || in_array($scanController, $appointModules))
                        $repeatScan($file, $nextNamespace, $scanController);
                    continue;
                }

                if (!str_ends_with($scanController, '.php'))
                    continue;

                $class = "{$namespace}\\" . substr($scanController, 0, strpos($scanController, '.php'));
                if (!class_exists($class))
                    throw new AnnotationException("Class: {$class} is not defined");
                $reflect = new ReflectionClass($class);
                // Filter classes with unmarked controller annotations
                if (
                    !$reflect->getAttributes(Controller::class) &&
                    !$reflect->getAttributes(ResourceMapping::class) &&
                    !$reflect->getAttributes(ApiResourceMapping::class)
                )
                    continue;

                $rootPath = $rootPath ?: 'Single';
                if (empty($modules) || !in_array($rootPath, $modules))
                    $modules[] = $rootPath;
                // When is callable of Parser
                if (is_callable($parseGenerator)) {
                    $parseGenerator($reflect, $rootPath);
                    continue;
                }
                // When is ArrayList of Parser
                if (!empty($parseGenerator)) {
                    foreach ($parseGenerator as $annotationParser) {
                        if (is_string($annotationParser)) {
                            if (!class_exists($annotationParser))
                                throw new AnnotationException("Parse of Annotation: {$annotationParser} is not exists");
                            $parser = new $annotationParser();
                            $parseClass = $annotationParser;
                        } else {
                            $parser = $annotationParser;
                            $parseClass = get_class($annotationParser);
                        }
                        if (!$parser instanceof Annotation) {
                            throw new AnnotationException("Class: {$parseClass} must instanceof Annotation");
                        }
                        $result = $parser->setReflectClass($reflect)
                            ->setConfig($config)
                            ->setCommand($command)
                            ->analysis($rootPath);

                        // When the controller is a resource router
                        $classic = $result['classic'] ?? 'general';
                        $module = $classic == 'resource' ? 'ResourceMapping' : $rootPath;
                        if (empty($modules) || !in_array($module, $modules))
                            $modules[] = $module;
                        if (!isset($analysisResult[$parseClass]))
                            $analysisResult[$parseClass] = [
                                'path' => $result['path'] ?? base_path('data/'),
                                'list' => [],
                            ];
                        $analysisResult[$parseClass]['list'][$module][$class] = $result;
                    }
                }
            }
        };
        // Recursive analysis of all annotations
        $repeatScan(base_path($basePath), $baseNamespace);

        // build all result of analysis
        if (empty($analysisResult))
            return $modules;

        foreach ($analysisResult as $parseClass => $analysis) {
            if (class_exists($parseClass) && method_exists($parseClass, 'build'))
                $parseClass::build($analysis['list'], $analysis['path']);
        }
        return $modules;
    }
}
