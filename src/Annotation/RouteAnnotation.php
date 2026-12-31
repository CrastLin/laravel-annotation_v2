<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Annotation;

use Crastlin\LaravelAnnotation\Annotation\Attributes\Route;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\Domain;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\Fallback;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\Group;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\Middleware;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\Prefix;
use Crastlin\LaravelAnnotation\Enum\Constraint;
use Crastlin\LaravelAnnotation\Enum\Method;
use Crastlin\LaravelAnnotation\Enum\ResourceEnum;
use ReflectionAttribute;
use stdClass;

/**
 * Routing class annotation parsing class
 * @author crastlin@163.com
 * @date 2024-1-8
 */
class RouteAnnotation extends Annotation
{

    /**
     * check route exists
     * @param string $path the request path string
     * @param string $mapBasePath the base path of map file cache
     * @param int $varCount
     * @return bool
     */
    static function exists(string $path, string $mapBasePath, ?array $mapRecords = null, ?array $resources = null, int $varCount = 0, &$datum = []): bool
    {
        if (is_null($mapRecords)) {
            $mapFile = "{$mapBasePath}/map.php";
            $mapRecords = is_file($mapFile) ? require $mapFile : [];
            if (empty($mapRecords))
                return false;
            $cacheFile = "{$mapBasePath}/cache.php";
            $cache = is_file($cacheFile) ? require $cacheFile : [];
            $resources = $cache['resources'] ?? [];
        }
        if (!empty($resources) && isset($resources[$path])) {
            $resource = $resources[$path];
            // Legacy caches stored a plain list of paths; keep trusting those.
            if (!is_array($resource))
                return true;
            $resourceClass = $resource['class'] ?? '';
            if ($resourceClass !== '' && class_exists($resourceClass)) {
                $file = (new \ReflectionClass($resourceClass))->getFileName();
                if (($resource['mtime'] ?? null) == filemtime($file)
                    && (empty($resource['hash']) || $resource['hash'] === md5_file($file)))
                    return true;
            }
            return false;
        }
        // Legacy cache format: resources were stored as a plain list of paths.
        if (!empty($resources) && in_array($path, $resources, true))
            return true;

        if (!empty($mapRecords) && array_key_exists($path, $mapRecords)) {
            foreach ($mapRecords[$path] as $cs => $map):
                if (!str_contains($cs, '-'))
                    break;
                list($minCount, $maxCount) = explode('-', $cs);
                if ($varCount > 0 && ($varCount < $minCount || $varCount > $maxCount))
                    continue;
                if (empty($map['name']))
                    break;
                $datum = $map;
                $actionList = explode('@', $map['name']);
                if (count($actionList) == 2) {
                    $controller = $actionList[0];
                    if (class_exists($controller) && method_exists($controller, $actionList[1])) {
                        // Check the modification time first (cheap stat), then the
                        // content hash. The hash catches edits made within the same
                        // second, which share an mtime and used to keep a stale cache.
                        if (!empty($map['mtime'])) {
                            $reflect = new \ReflectionClass($controller);
                            $file = $reflect->getFileName();
                            if ($map['mtime'] == filemtime($file)) {
                                if (empty($map['hash']) || $map['hash'] === md5_file($file))
                                    return true;
                            }
                        }
                    }
                }
                break;
            endforeach;
            return false;
        }
        // repeat check base path
        $pathList = explode('/', $path);
        if (count($pathList) > 1) {
            array_pop($pathList);
            return self::exists(join('/', $pathList), $mapBasePath, $mapRecords, $resources, ++$varCount, $datum);
        }
        return false;
    }


    // Resolving resource routing
    protected function matchResourceRoute(\ReflectionAttribute $classAttribute, \stdClass $resource): bool
    {
        if (!in_array($classAttribute->getName(), [Route\ResourceMapping::class, Route\ApiResourceMapping::class]))
            return false;
        $ts = explode('\\', $classAttribute->getName());
        $annotation = array_pop($ts);
        $resource->annotation = str_ends_with($annotation, 'Mapping') ? substr($annotation, 0, -7) : $annotation;
        $resource->method = $classAttribute->getName() == Route\ApiResourceMapping::class ? 'api' : 'general';
        $annotation = $classAttribute->newInstance();
        $resource->path = !empty($annotation->path) ? ltrim($annotation->path, '/') : $resource->ct;
        if (!empty($annotation->only) && ResourceEnum::isMatchedAll($annotation->only))
            $resource->only = $annotation->only;
        if (!empty($annotation->except) && ResourceEnum::isMatchedAll($annotation->except))
            $resource->except = $annotation->except;
        if (!empty($annotation->names))
            $resource->names = $annotation->names;
        if (!empty($annotation->parameters))
            $resource->parameters = $annotation->parameters;
        if (!empty($annotation->scoped))
            $resource->scoped = $annotation->scoped;
        $resource->isShallow = str_contains($resource->path, '.') && $annotation->isShallow;
        if (!empty($annotation->missingRedirect))
            $resource->missingRedirect = $annotation->missingRedirect;
        return true;
    }


    // Analyzing Routing Group Configuration
    protected function matchRouteGroup(\ReflectionAttribute $classAttribute, \stdClass $map): bool
    {
        if (!in_array($classAttribute->getName(), [Group::class, Prefix::class, Domain::class, Middleware::class]))
            return false;
        switch ($classAttribute->getName()) {
            case Group::class:
                $annotation = $classAttribute->newInstance();
                $map->domain = $annotation->domain ?: $map->domain;
                $map->prefix = $annotation->prefix ?: $map->prefix;
                $map->middleware = self::mergeMiddleware($map->middleware ?? [], $annotation->middleware);
                break;
            case Prefix::class:
                if (!$map->prefix) {
                    $annotation = $classAttribute->newInstance();
                    $map->prefix = $annotation->prefix;
                }
                break;
            case Domain::class:
                if (!$map->domain) {
                    $annotation = $classAttribute->newInstance();
                    $map->domain = $annotation->domain;
                }
                break;
            case Middleware::class:
                $annotation = $classAttribute->newInstance();
                $map->middleware = self::mergeMiddleware($map->middleware ?? [], $annotation->middleware);
                break;
        }
        return true;
    }

    protected static function mergeMiddleware(string|array $existing, string|array $incoming): array
    {
        $toList = static fn(string|array $m) => array_values(array_filter(is_array($m) ? $m : [$m], static fn($v) => $v !== '' && $v !== null));
        return array_values(array_unique(array_merge($toList($existing), $toList($incoming))));
    }


    /**
     * Match all route annotations
     *
     * @param stdClass $std
     * @param array<ReflectionAttribute> $attributes
     * @return bool
     */
    protected function matchAllRoute(stdClass $std, array $attributes, string $module, ?stdClass $map = null): bool
    {
        $std->domain = '';
        $std->prefix = '';
        $std->middleware = [];
        $std->method = '';
        $std->methods = [];
        $std->path = '';
        $std->name = '';
        $std->pattern = '';
        $std->keys = [];
        $std->values = [];
        foreach ($attributes as $attribute) {
            $class = $attribute->getName();
            $classStrList = explode('\\', $class);
            $routeAnnotation = array_pop($classStrList);
            if ($class == Route::class || (join('\\', $classStrList) == __NAMESPACE__ . '\\Attributes\\Route' && !str_contains($routeAnnotation, 'ResourceMapping'))) {
                // Fallback is handled separately by analysis() and never maps to a path.
                if ($class === Fallback::class)
                    continue;
                if (!$this->matchRouteGroup($attribute, $std)) {
                    if (!empty($std->path))
                        continue;
                    $annotation = $attribute->newInstance();
                    if (!empty($annotation->methods))
                        $std->methods = $annotation->methods;
                    $std->path = !empty($annotation->path) ? $annotation->path : "{$map->ct}/{$std->action}";
                    // Keep an explicit name only; the generator derives a default
                    // from the resolved path so prefix/module stay consistent.
                    $std->name = !empty($annotation->name) ? $annotation->name : '';
                    if (!empty($annotation->method))
                        $std->method = $annotation->method;
                    if (!empty($annotation->where))
                        $std->where = $annotation->where;
                    if (!empty($annotation->pattern))
                        $std->pattern = $annotation->pattern;
                    if (!empty($annotation->keys))
                        $std->keys = $annotation->keys;
                    if (!empty($annotation->values))
                        $std->values = $annotation->values;
                }
            }
        }
        if (!empty($std->path))
            $map->routeList[] = $std;
        return !empty($std->path);
    }

    // Analyze routing annotations
    protected function analysis(mixed ...$parameters): array
    {
        $module = !empty($parameters[0]) ? $parameters[0] : 'Single';
        $rootGroup = $this->config['route']['root_group'] ?? [];
        $moduleGroup = $rootGroup[$module] ?? [];

        $classAttributes = $this->reflectClass->getAttributes();
        $map = new stdClass();
        $map->module = $module;
        [$map->controller, $map->ct] = $this->getController();
        $map->mtime = filemtime($this->reflectClass->getFileName());
        $map->hash = md5_file($this->reflectClass->getFileName());
        $map->domain = $moduleGroup['domain'] ?? '';
        $map->prefix = $moduleGroup['prefix'] ?? '';
        $map->middleware = $moduleGroup['middleware'] ?? [];
        $map->classic = 'general';
        $map->routeList = [];
        $map->fallback = null;

        // match single action route
        $single = new stdClass();
        $single->ct = $map->ct;
        $single->action = 'invoke';
        if ($this->matchAllRoute($single, $classAttributes, $module, $map)) {
            $map->classic = 'single';
            return [
                'module' => $module,
                'path' => $this->basePath,
                'data' => $map,
                'classic' => 'single',
            ];
        }

        // match resource route
        $resource = new stdClass();
        $resource->ct = $map->ct;
        $resource->classic = 'resource';
        $resource->mtime = $map->mtime;
        $resource->hash = $map->hash;
        // 预置分组字段并继承 root_group，避免 matchRouteGroup 读取未定义属性，
        // 同时让类级 #[Group] 能覆盖 root_group 的默认值。
        $resource->domain = $map->domain;
        $resource->prefix = $map->prefix;
        $resource->middleware = $map->middleware;
        // Get class annotations for the current class
        foreach ($classAttributes as $classAttribute) {
            // 不 break：资源注解与分组注解需全部处理，注解声明顺序不应影响分组生效（原 H4）。
            $this->matchResourceRoute($classAttribute, $resource);
            // 该循环同时服务 general 与 resource 路由：分组既要写入 $map（general 路由依赖，
            // 保持原行为），也要写入 $resource（resource 读取 $group->*，原 H4）。
            $this->matchRouteGroup($classAttribute, $map);
            $this->matchRouteGroup($classAttribute, $resource);
        }

        if (!empty($resource->path)) {
            return [
                'module' => $module,
                'path' => $this->basePath,
                'data' => $resource,
                'classic' => 'resource',
            ];
        }

        // Get class annotations for the current class
        foreach ($this->reflectClass->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            // A fallback action is registered once per module and never mapped to a path.
            if ($fallbackAttributes = $method->getAttributes(Fallback::class)) {
                if (empty($map->fallback)) {
                    $fallback = $fallbackAttributes[0]->newInstance();
                    $map->fallback = [
                        'action' => "{$this->reflectClass->getName()}@{$method->getName()}",
                        'name' => $fallback->name ?? '',
                    ];
                }
                continue;
            }
            $attributes = $method->getAttributes();
            $std = new \stdClass();
            $std->action = $method->getName();
            // match interceptors
            InterceptorAnnotation::matchInterceptors($method, $std, $map);
            // match all routes
            $this->matchAllRoute($std, $attributes, $module, $map);
        }
        return [
            'module' => $module,
            'path' => $this->basePath,
            'data' => $map,
            'classic' => 'general',
        ];
    }


    /**
     * Resolve routing paths
     *
     * @param string $path
     * @return array
     */
    static function parseRoutingPath(string $path): array
    {
        $minCount = $maxCount = 0;
        $vars = '';
        $keys = [];
        // 参数名首字母允许大写（如 {ID}），否则 RouteWhereIn/where 约束丢失（原 M13）。
        if (!empty($path) && preg_match_all('~(\{[A-Za-z_][\w?]*})~', $path, $matches)) {
            $path = str_replace($matches[0], '', $path);
            $pathStringList = explode('/', $path);
            $optCount = 0;
            foreach ($matches[0] as $k => $value) {
                $keys[] = str_replace(['{', '}', '?'], '', $value);
                if (str_contains($value, '?'))
                    ++$optCount;
            }
            $path = join('/', array_filter($pathStringList));
            $maxCount = count($matches[0]);
            $vars = join(',', $matches[0]);
            $minCount = $maxCount - $optCount;
        }
        return [$path, $minCount, $maxCount, $vars, $keys];
    }

    /**
     * Create routing configuration
     *
     * @param array $analysisResult
     * @param string $savePath
     * @return void
     * @throws AnnotationException
     */
    /**
     * 原子写入生成文件：先写同目录临时文件再 rename，避免并发/中断留下半截 PHP 文件
     * 导致 require 解析错误。临时名含随机后缀，规避 ZTS 多线程共享 PID 的碰撞（原 H6/M9）。
     */
    protected static function atomicWrite(string $file, string $content): void
    {
        $dir = dirname($file);
        if (!is_dir($dir))
            mkdir($dir, 0755, true);
        $tmpFile = $file . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(4));
        try {
            if (file_put_contents($tmpFile, $content) === false)
                throw new AnnotationException("Failed to write temporary route file: {$tmpFile}");
            if (!rename($tmpFile, $file))
                throw new AnnotationException("Failed to rename temporary route file: {$tmpFile} -> {$file}");
        } finally {
            if (is_file($tmpFile))
                @unlink($tmpFile);
        }
    }

    static function build(array $analysisResult, string $savePath): void
    {
        // Build routes by all of Controllers
        $builderTime = date('Y-m-d');
        $baseRouteContent = "<?php\r\n /**\r\n * Generate all controller routes for the current group \r\n * @Author crastlin@163.com\r\n * @Date {$builderTime}\r\n * @description This routing file is generated by routing annotations with one click. \r\n * @description It is recommended to automatically enable generation in the development environment. \r\n * @description Considering improving performance in production environments, it is recommended to use one click command line generation. \r\n * @using sudo -u {user}.{group} php artisan annotation:route \r\n */\r\n";
        $mapSet = [];
        $modules = [];
        $prefixes = [];
        $resources = [];
        $interceptors = [];
        $fallbacks = [];
        foreach ($analysisResult as $module => $saveCache) {
            $modules[] = $module;
            $routeContent = "{$baseRouteContent}\r\n";
            $module == 'ResourceMapping' ? self::generateResourceRoutes($module, $saveCache, $routeContent, $mapSet, $prefixes, $resources) : self::generateGeneralRoutes($module, $saveCache, $routeContent, $mapSet, $prefixes, $interceptors, $fallbacks);
        }

        // fallback 全局唯一：Laravel 只有第一条 fallback 生效，多模块各自注册会造成
        // 死代码与行为不确定（原 H5）。跨模块收集后统一注册一次，重名显式告警。
        if (!empty($fallbacks)) {
            $first = $fallbacks[0];
            $fallbackName = !empty($first['name']) ? '->name(' . var_export($first['name'], true) . ')' : '';
            $fallbackContent = "{$baseRouteContent}\r\nRoute::fallback("
                . var_export($first['action'], true) . "){$fallbackName};\r\n";
            self::atomicWrite("{$savePath}GlobalFallback/route.php", $fallbackContent);
            $modules[] = 'GlobalFallback';
            if (count($fallbacks) > 1) {
                $names = array_values(array_unique(array_filter(array_column($fallbacks, 'name'))));
                if (count($names) < count($fallbacks)) {
                    error_log('[annotation] Multiple #[Fallback] routes detected; only the first is registered. '
                        . 'Duplicate fallback names may have been ignored. Actions: '
                        . implode(', ', array_column($fallbacks, 'action')));
                }
            }
        }

        // save route cache status
        if (!is_dir($savePath))
            mkdir($savePath, 0755, true);
        self::atomicWrite("{$savePath}map.php", "<?php\r\nreturn " . var_export($mapSet, true) . ';');
        // save modules cache
        $cache = ['modules' => $modules, 'prefixes' => $prefixes, 'resources' => $resources];
        self::atomicWrite("{$savePath}cache.php", "<?php\r\nreturn " . var_export($cache, true) . ';');
        self::atomicWrite("{$savePath}interceptor.php", "<?php\r\nreturn " . var_export($interceptors, true) . ';');
    }

    // Generate ResourceMapping routing configuration file through operation
    protected static function generateResourceRoutes(
        string $module,
        array  $saveCache,
        string $commonRouteContent,
        array  &$mapSet = [],
        array  &$prefixes = [],
        array  &$resources = []
    ): void
    {
        $routeContent = '';
        $path = '';
        foreach ($saveCache as $class => $result) {
            list($group, $path) = [
                $result['data'] ?? new \stdClass(),
                !empty($path) ? $path : ($result['path'] ?? base_path('data/routes/')),
            ];
            if (empty($group->path))
                continue;
            // 将类级 prefix 直接拼进资源路径：Laravel 的 RouteRegistrar::resource() 在
            // Provider 的 group 文件加载模型下不会把 prefix() 应用到资源 URI（原 H4 续），
            // 而拼进 path 与 general 路由处理一致，必定生效。
            $resourcePath = $group->path;
            if (!empty($group->prefix)) {
                $prefix = rtrim($group->prefix, '/');
                if ($prefix !== '' && (empty($prefixes) || !in_array($prefix, $prefixes)))
                    $prefixes[] = $prefix;
                $resourcePath = $prefix . '/' . ltrim($group->path, '/');
            }
            $routeContent .= "// ResourceMapping routing generation for controller {$class}\r\nRoute::";
            // Store freshness metadata so a changed resource controller also
            // triggers a rebuild instead of being trusted forever.
            $resources[$resourcePath] = [
                'class' => $class,
                'mtime' => $group->mtime,
                'hash' => $group->hash ?? null,
            ];
            if (!empty($group->domain)) {
                $routeContent .= 'domain(' . var_export($group->domain, true) . ")\r\n->";
            }
            if (!empty($group->middleware)) {
                $routeContent .= 'middleware(' . var_export($group->middleware, true) . ")\r\n->";
            }
            $resourceMethod = !empty($group->annotation) ? lcfirst($group->annotation) : 'resource';
            $routeContent .= $resourceMethod . '(' . var_export($resourcePath, true) . ", {$class}::class)";
            if (!empty($group->only)) {
                $routeContent .= "\r\n->only(" . var_export(ResourceEnum::getValuesByEnums($group->only), true) . ")";
            }
            if (!empty($group->except)) {
                $routeContent .= "\r\n->except(" . var_export(ResourceEnum::getValuesByEnums($group->except), true) . ")";
            }

            if (!empty($group->names))
                $routeContent .= "\r\n->names(" . var_export($group->names, true) . ")";

            if (!empty($group->parameters))
                $routeContent .= "\r\n->parameters(" . var_export($group->parameters, true) . ")";

            if (!empty($group->scoped))
                $routeContent .= "\r\n->scoped(" . var_export($group->scoped, true) . ")";

            if (!empty($group->isShallow) && str_contains($group->path, '.'))
                $routeContent .= "\r\n->shallow()";

            if (!empty($group->missingRedirect)) {
                $routeContent .= "\r\n->missing(function (){\r\n\t\t\treturn Redirect::route(" . var_export($group->missingRedirect, true) . ");\r\n})";
            }
            $routeContent .= ";\r\n";

            $mapSet[$resourcePath]['0-0'] = [
                'name' => $class,
                'mtime' => $group->mtime,
                'hash' => $group->hash ?? null,
                'vars' => [],
            ];
        }
        self::atomicWrite("{$path}{$module}/resource.php", "{$commonRouteContent}\r\n{$routeContent}");
    }


    // Generate General routing configuration file through operation
    protected static function generateGeneralRoutes(
        string $module,
        array  $saveCache,
        string $commonRouteContent,
        array  &$mapSet = [],
        array  &$prefixes = [],
        array  &$interceptors = [],
        array  &$fallbacks = []
    ): void
    {
        $path = '';
        $routeContent = '';
        foreach ($saveCache as $class => $result) {
            list($group, $path) = [
                $result['data'] ?? new \stdClass(),
                $result['path'] ?? base_path('data/routes/'),
            ];
            // fallback 统一收集到 build()，由 build() 全局只注册一次（原 H5）。
            if (!empty($group->fallback)) {
                $fallbacks[] = $group->fallback;
            }
            if (empty($group->routeList))
                continue;
            $routeContent .= "// Routing generation of controller {$class}\r\nRoute::";
            $hasDomain = false;
            if (!empty($group->domain)) {
                $hasDomain = true;
                $routeContent .= 'domain(' . var_export($group->domain, true) . ")\r\n->";
            }
            $prefix = '';
            if (!empty($group->prefix)) {
                $prefix = rtrim($group->prefix, '/');
                $prefixes[] = $prefix;
                $routeContent .= 'prefix(' . var_export($prefix, true) . ")\r\n->";
                $prefix .= '/';
            }
            if (!empty($group->middleware)) {
                $routeContent .= 'middleware(' . var_export($group->middleware, true) . ")\r\n->";
            }
            if ($group->classic == 'single') {
                $route = $group->routeList[0] ?? $group;
                $singleRoute = self::generateSubRoute($mapSet, $route, $group, $class, $hasDomain, $prefix, $module, $interceptors);
                $routeContent .= substr($singleRoute, strlen('Route::')) . ";\r\n";
                continue;
            }
            $routeContent .= "controller({$class}::class)->group(function(){\r\n";
            foreach ($group->routeList as $route) {
                $routeContent .= self::generateSubRoute($mapSet, $route, $group, $class, $hasDomain, $prefix, $module, $interceptors) . ";\r\n";
            }
            $routeContent .= "});\r\n";
        }
        self::atomicWrite("{$path}{$module}/route.php", "{$commonRouteContent}\r\n{$routeContent}");
    }

    protected static function generateSubRoute(array &$mapSet, stdClass $route, stdClass $group, string $class, bool $hasDomain, string $prefix, string $module, array &$interceptors): string
    {
        // put interceptor data into Request
        $req = "Request::";
        // join all routing configuration code
        $subRouteContent = "Route::";
        if (!empty($route->domain) && !$hasDomain)
            $subRouteContent .= 'domain(' . var_export($route->domain, true) . ")\r\n->";
        $childPrefix = '';
        if (!empty($route->prefix)) {
            $childPrefix = rtrim($route->prefix, '/');
            $subRouteContent .= 'prefix(' . var_export($childPrefix, true) . ")\r\n->";
            $childPrefix .= '/';
        }
        if (!empty($route->middleware)) {
            $subRouteContent .= 'middleware(' . var_export($route->middleware, true) . ")\r\n->";
        }
        // save controller file status
        [$basePath, $minCount, $maxCount, $vars, $keys] = self::parseRoutingPath($prefix . $childPrefix . $route->path);
        $mapSet[$basePath]["{$minCount}-{$maxCount}"] = [
            'name' => "{$class}@{$route->action}",
            'mtime' => $group->mtime,
            'hash' => $group->hash ?? null,
            'vars' => $vars,
        ];
        if (!empty($route->locker) || !empty($route->methodValidation) || !empty($route->parameterValidation)) {
            $inter = new stdClass();
            if (!empty($route->locker))
                $inter->locker = $route->locker;
            if (!empty($route->methodValidation))
                $inter->methodValidation = $route->methodValidation;
            if (!empty($route->parameterValidation))
                $inter->parameterValidation = $route->parameterValidation;
            $interceptors["{$class}@{$route->action}"] = $inter;
        }

        if (!empty($route->methods)) {
            $subRouteContent .= 'match(' . var_export(Method::getValuesByEnums($route->methods), true) . ', ';
        } else {
            $subRouteContent .= strtolower($route->method->value) . "(";
        }
        $action = $group->classic == 'single' ? "{$class}::class" : var_export("{$class}@{$route->action}", true);
        $subRouteContent .= var_export($route->path, true) . ", {$action})";
        // An explicit #[XxxMapping(name: ...)] wins; otherwise derive the name
        // from the resolved path so module/prefix stay consistent.
        if (!empty($route->name)) {
            $name = $route->name;
        } else {
            $name = str_replace('/', '.', $basePath);
            $name = $prefix ? $name : "{$module}.{$name}";
        }
        $subRouteContent .= '->name(' . var_export($name, true) . ')';
        $pattern = !empty($route->pattern) && $route->pattern instanceof Constraint ? $route->pattern : Constraint::MATCH;
        if ($pattern) {
            switch ($pattern) {
                case Constraint::MATCH:
                    if (isset($route->where)) {
                        if (empty($route->where))
                            throw new AnnotationException("{$class}->{$route->action} #[RouteWhere] The parameter where cannot be empty");
                        $subRouteContent .= "\r\n->where(" . var_export($route->where, true) . ")";
                    }
                    break;
                case Constraint::IN:
                    if (empty($route->keys))
                        throw new AnnotationException("{$class}->{$route->action} #[RouteWhereIn] The parameter keys cannot be empty");
                    if (empty($route->values))
                        throw new AnnotationException("{$class}->{$route->action} #[RouteWhereIn] The parameter values cannot be empty");
                    $values = is_array($route->values) ? $route->values : explode(',', $route->values);
                    $keyList = is_array($route->keys) ? $route->keys : explode(',', $route->keys);
                    $subRouteContent .= "\r\n->whereIn(" . var_export($keyList, true) . ", " . var_export($values, true) . ")";
                    break;
                default:
                    $name = ucfirst($pattern->value);
                    if (empty($route->keys))
                        throw new AnnotationException("{$class}->{$route->action} #[RouteWhere{$name}] The parameter keys cannot be empty");
                    $keyList = $route->keys == '*' ? $keys : explode(',', $route->keys);
                    $subRouteContent .= "\r\n->where" . $name . '(' . var_export($keyList, true) . ')';
            }
        }
        return $subRouteContent;
    }

}
