<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Annotation;

use Crastlin\LaravelAnnotation\Annotation\Attributes\SyncLock;
use Crastlin\LaravelAnnotation\Annotation\Attributes\SyncLockByToken;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation;
use Crastlin\LaravelAnnotation\Enum\Rule;
use Crastlin\LaravelAnnotation\Extra\ResponseCode;
use Crastlin\LaravelAnnotation\Extra\Validate;
use Crastlin\LaravelAnnotation\Utils\RedisClient;
use Crastlin\LaravelAnnotation\Utils\TurnBack;

class InterceptorAnnotation extends Annotation
{

    static function matchInterceptors(\ReflectionMethod $method, ?\stdClass &$interceptor, \stdClass $map): void
    {
        $attributes = $method->getAttributes();
        $lock = new \stdClass();
        $methodName = $method->getName();
        $methodValidationList = [];
        $interceptor = $interceptor ?: new \stdClass();
        foreach ($attributes as $attribute) {
            $name = $attribute->getName();

            $annotation = $attribute->newInstance();
            switch ($name) {
                // match sync lock annotation
                case in_array($name, [SyncLock::class, SyncLockByToken::class]):
                    $lock->name = !empty($annotation->name) ? $annotation->name : self::humpToUnderline("{$map->module}_{$map->controller}_{$methodName}");
                    $lock->annotation = $name;
                    $lock->expire = $annotation->expire ?? 300;
                    $lock->code = $annotation->code ?? ResponseCode::IS_LOCKED;
                    $lock->msg = $annotation->msg ?? 'The method is locking...';
                    $lock->response = $annotation->response ?? [];
                    $lock->once = !empty($annotation->once);
                    $lock->prefix = $annotation->prefix ?? '';
                    $lock->suffix = $annotation->suffix ?? '';
                    $lock->suffixes = $annotation->suffixes ?? [];
                    $interceptor->locker = $lock;
                    break;
                // match validation
                case $attribute->getName() == Validation::class || $annotation instanceof Validation\ValidateBase:
                    $validate = new \stdClass();
                    self::matchAllValidation($validate, $annotation, $attribute, $method->getName());
                    $methodValidationList[] = $validate;
                    break;
            }
        }
        if (!empty($methodValidationList)) {
            $interceptor->methodValidation = $methodValidationList;
            unset($methodValidationList);
        }
        // Match all parameter annotations
        $parameters = $method->getParameters();
        $parameterValidation = [];
        foreach ($parameters as $parameter) {
            $parameterName = $parameter->getName();
            foreach ($parameter->getAttributes() as $attribute) {
                $attributeName = $attribute->getName();
                if ($attributeName != Validation::class && !is_subclass_of($attributeName, Validation\ValidateBase::class))
                    continue;
                $annotation = $attribute->newInstance();
                $validate = new \stdClass();
                self::matchAllValidation($validate, $annotation, $attribute, $parameter->getName());
                $parameterValidation[$parameterName][] = $validate;
            }
            if (!empty($parameterValidation))
                $interceptor->parameterValidation = $parameterValidation;
        }
    }

    /**
     * Match all validator annotation classes
     * @param \stdClass $validate
     * Collect validator data data objects
     * @param object $annotation
     * Verifier Annotation Instance Class
     * @param \ReflectionAttribute $attribute
     * Annotation reflection class for methods or parameters
     * @param string $name
     * Annotate the host name
     * @return void
     */
    static function matchAllValidation(\stdClass $validate, object $annotation, \ReflectionAttribute $attribute, string $name): void
    {
        $validate->validator = $attribute->getName();
        $validate->field = !empty($annotation->field) ? $annotation->field : $name;
        $validate->rule = $annotation->rule instanceof Rule ? $annotation->rule->value : $annotation->rule;
        $validate->attribute = !empty($annotation->attribute) ? $annotation->attribute : $annotation->field;
        $validate->message = $annotation->message ?? '';
        if (isset($annotation->ruleValue))
            $validate->ruleValue = $annotation->ruleValue;
        if ($attribute->getName() == Validation::class) {
            $validate->class = $annotation->class ?? '';
            $validate->rules = $annotation->rules ?? [];
            $validate->messages = $annotation->messages ?? [];
            $validate->attributes = $annotation->attributes ?? [];
        }
    }

    protected function analysis(...$parameters): array
    {
        if ($this->reflectClass->isAbstract())
            return [];
        $interceptor = new \stdClass();
        $module = !empty($parameters[0]) ? $parameters[0] : 'Single';
        $interceptor->module = $module;
        [$interceptor->controller, $interceptor->ct] = $this->getController();
        $interceptor->list = [];
        $methodList = $this->reflectClass->getMethods(\ReflectionMethod::IS_PUBLIC);
        foreach ($methodList as $method) {
            $std = new \stdClass();
            $std->action = $method->getName();
            self::matchInterceptors($method, $std, $interceptor);
            $interceptor->list[] = $std;
        }
        return [
            'module' => $module,
            'path' => $this->basePath,
            'data' => $interceptor,
        ];
    }

    static function build(array $analysisResult, string $savePath): void
    {
        // todo
    }


    function handle(string $action, ?array $datum = [], ?callable $callback = null, ?\stdClass &$interceptor = null, ?callable $inputDatum = null): TurnBack
    {
        $config = config('annotation');
        $interceptorConfig = $config['interceptor'] ?? [];
        list($lockConfig, $validateConfig, $redisConfig) = [
            $interceptorConfig['lock'] ?? [],
            $interceptorConfig['validate'] ?? [],
            $config['redis']['master'] ?? ($config['redis']['slave'] ?? []),
        ];

        if (!$interceptor) {
            $interceptorConfig = Annotation::getAnnotationCache('interceptor', 'routes', $config);
            if (empty($interceptorConfig) || !array_key_exists($action, $interceptorConfig))
                return TurnBack::intoResult(ResponseCode::PASSED, 'passed');

            $interceptor = $interceptorConfig[$action];
            $interceptor = $interceptor ?: new \stdClass();
            $interceptor->response = $interceptorConfig['response'] ?? [];
        }

        $releaseLocker = null;
        // Synchronized concurrent locks for interceptors
        if (!empty($lockConfig['case']) && !empty($interceptor->locker)) {
            $annotation = $interceptor->locker;
            $annotation->prefix = $annotation->prefix ? "{$annotation->prefix}:" : '';
            $lockerKey = "{$annotation->prefix}{$annotation->name}";

            if (!empty($interceptor->locker->annotation) && $interceptor->locker->annotation == SyncLockByToken::class && !empty($lockConfig['token']))
                $annotation->suffix = $lockConfig['token'];

            if (!empty($annotation->suffix) || !empty($annotation->suffixes)) {
                $annotation->suffixes = $annotation->suffixes ?? [];
                if (!empty($annotation->suffix))
                    $annotation->suffixes[] = $annotation->suffix;
                $suffixKey = '';
                foreach ($annotation->suffixes as $suffix):
                    if (preg_match('~^\{([\w\.]+)\}$~', $suffix, $matches) && !empty($matches[1])) {
                        $suffixList = explode('.', $matches[1]);
                        $count = count($suffixList);
                        list($method, $field) = [
                            $count >= 2 ? $suffixList[0] : 'input',
                            $count >= 2 ? join('.', array_slice($suffixList, 1)) : $suffixList[0],
                        ];
                        $value = !is_null($inputDatum) ? $inputDatum($method, $field) : null;
                        $value = !is_null($value) ? $value : ($datum[$field] ?? '');
                        $suffixKey .= is_string($value) ? $value : serialize($value);
                    } else {
                        $suffixKey .= ltrim($suffix, ':');
                    }
                endforeach;
                $lockerKey .= ':' . md5($suffixKey);
            }
            $redis = RedisClient::singleton(!empty($redisConfig['db']) ? (int)$redisConfig['db'] : 0, $redisConfig)->getInstance();

            $lockToken = uniqid('lock_', true);
            $expire = $annotation->expire ?? (!empty($lockConfig['expire']) && is_numeric($lockConfig['expire']) ? $lockConfig['expire'] : 300);
            if (!$redis->set($lockerKey, $lockToken, ['nx', 'ex' => $expire])) {
                $response = !empty($annotation->response) ? $annotation->response : ['code' => $annotation->code ?? 500, 'msg' => $annotation->msg ?? 'Request busy, please try again later'];
                $code = $response['code'] ?? ResponseCode::IS_LOCKED;
                $code = $code instanceof \Crastlin\LaravelAnnotation\Extra\ResponseCodeEnum ? $code->value : (is_numeric($code) ? (int)$code : ResponseCode::IS_LOCKED->value);
                return TurnBack::intoResult(ResponseCode::IS_LOCKED, 'is returned', ['code' => $code, 'msg' => !empty($response['msg']) ? $response['msg'] : 'Request busy, please try again later']);
            }
            if (empty($annotation->once))
                $releaseLocker = function () use ($redis, $lockerKey, $lockToken) {
                    $script = "if redis.call('get', KEYS[1]) == ARGV[1] then return redis.call('del', KEYS[1]) else return 0 end";
                    return $redis->eval($script, [$lockerKey, $lockToken], 1);
                };
        }
        // 将验证与回调统一纳入 try/finally，确保任一环节（含验证器抛异常）都能释放已持有的锁，
        // 避免校验类缺失等异常导致锁在 TTL（默认 86400s）内无法释放（原 H2：校验在 try 之外）。
        try {
            // Execute the current method annotation validator
            if (!empty($validateConfig['case']) &&
                !empty($interceptor->methodValidation) &&
                $errText = $this->runValidation($interceptor->methodValidation, $datum)
            ) {
                return TurnBack::intoResult(ResponseCode::PARAMETER_ERROR, $errText);
            }

            !is_null($callback) && $callback();
            return TurnBack::intoResult(ResponseCode::SUCCESS, 'success');
        } finally {
            $releaseLocker && $releaseLocker();
        }
    }


    // create validator
    function runValidation(array $validatorList, array $data): string
    {
        $rules = $messages = $attributes = [];
        foreach ($validatorList as $validator) {
            $cs = explode('\\', $validator->validator);
            $ruleClass = array_pop($cs);
            if ($ruleClass == 'Validation') {
                if (!empty($validator->class)) {
                    $class = '\\' . $validator->class;
                    if (!class_exists($validator->class))
                        throw new AnnotationException("Validation Class: {$class} is not exists");
                    $validate = new $class();
                    if (!$validate instanceof Validate)
                        throw new AnnotationException("Validation Class: {$class} must instanceof " . Validate::class);
                    $validate = $validate->setData($data)->validate();
                    if ($validate->fails())
                        return $validate->errors()->first();
                    continue;
                }
                // general validator annotation
                if (!empty($validator->rules)) {
                    foreach ($validator->rules as $field => $rule) {
                        $ruleList = !empty($rule) ? (is_array($rule) ? $rule : explode('|', $rule)) : [];
                        if (!empty($rules) && array_key_exists($field, $rules)) {
                            array_push($rules[$field], ...$ruleList);
                        } else {
                            $rules[$field] = $ruleList;
                        }
                    }
                } else {
                    $rulesList = $rules[$validator->field] ?? [];
                    $ruleList = !empty($validator->rule) ? explode('|', $validator->rule) : [];
                    $rulesList = !empty($ruleList) ? array_merge($rulesList, $ruleList) : $rulesList;
                    $rules[$validator->field] = $rulesList;
                }
                if (!empty($validator->messages)) {
                    $messages = array_merge($messages, $validator->messages);
                } elseif (!empty($validator->message)) {
                    $messages["{$validator->field}.{$validator->rule}"] = $validator->message;
                }
                if (!empty($validator->attributes)) {
                    foreach ($validator->attributes as $field => $attribute) {
                        $attributes[$field] = $attribute ?: ($attributes[$field] ?? '');
                    }
                    $attributes = array_merge($attributes, $validator->attributes);
                } elseif (!empty($validator->attribute)) {
                    $attributes[$validator->field] = $validator->attribute;
                }
            } else {
                $rule = $validator->rule ?? self::humpToUnderline($ruleClass);
                if (!isset($rules[$validator->field]))
                    $rules[$validator->field] = [];
                if (isset($validator->ruleValue))
                    $rule .= ":{$validator->ruleValue}";
                $rules[$validator->field][] = $rule;
                $ruleName = explode(':', $rule)[0];
                $messages["{$validator->field}.{$ruleName}"] = $validator->message;
                if (empty($attributes[$validator->field]) || $attributes[$validator->field] == $validator->field)
                    $attributes[$validator->field] = !empty($validator->attribute) ? $validator->attribute : $validator->field;

            }
        }
        if (!empty($rules)) {
            $messages = array_filter($messages, function ($message) {
                return !empty($message);
            });
            $validate = new Validate($rules, $messages, $attributes);
            $validate = $validate->setData($data)->validate();
            if ($validate->fails())
                return $validate->errors()->first();
        }
        return '';
    }

}
