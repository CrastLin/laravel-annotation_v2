<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Utils\Traits;

use Crastlin\LaravelAnnotation\Annotation\Annotation;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Input\All;
use Crastlin\LaravelAnnotation\Enum\InjectionEnum;
use Crastlin\LaravelAnnotation\Extra\ResponseCode;
use Crastlin\LaravelAnnotation\Extra\ResponseCodeEnum;
use Crastlin\LaravelAnnotation\Extra\RuntimeException;
use Crastlin\LaravelAnnotation\Facades\Injection;
use ReflectionClass;

trait InvokeTrait
{
    use SetterTrait;

    protected ?\ReflectionClass $reflectClass;

    #[All]
    protected array $data = [];

    protected ResponseCodeEnum $resCode = ResponseCode::PARAMETER_ERROR;

    protected string $errText = '';
    protected string $notice = 'success';

    protected array $result = [];

    protected string $requestId = '';

    protected int $attributeSerialNum = 0;

    function getResCode(): int
    {
        return $this->resCode->value;
    }

    function getRawResCode(): ResponseCodeEnum
    {
        return $this->resCode;
    }

    function getError(): string
    {
        return $this->errText ?: '';
    }

    function getNotice(): string
    {
        return $this->notice ?: '';
    }

    function getResult(): array
    {
        return $this->result ?: [];
    }

    function getResponse(): array
    {
        return [
            'code' => $this->resCode->value,
            'msg' => in_array($this->resCode, [ResponseCode::SUCCESS, ResponseCode::PASSED]) ? $this->notice : $this->errText,
            'data' => $this->result ?: new \stdClass(),
            'requestId' => $this->requestId ?: '',
        ];
    }

    static function newInstanceByParent(string $name = '', ...$params): static
    {
        $baseNameSpace = explode('\\', static::class);
        array_pop($baseNameSpace);
        $baseNameSpace = join('\\', $baseNameSpace);
        $name = $name ? (str_contains($name, '\\') ? $name : $baseNameSpace . '\\' . $name) : static::class;
        if (!class_exists($name))
            throw new RuntimeException("class: {$name} is not exists", 601);
        $reflectClass = Injection::exists("reflect.{$name}") ? Injection::take("reflect.{$name}") : new ReflectionClass($name);
        // inject constructor
        if ($constructor = $reflectClass->getConstructor())
            Annotation::handleInvokeAnnotation($name, $constructor, [], $params, true, true);
        $instance = new $name(...$params);
        Injection::injectWithObject($instance, $reflectClass);
        return $instance;
    }

    static function newInstance(...$params): static
    {
        return static::newInstanceByParent('', ...$params);
    }

    function init(): void
    {

    }

    function invokeBefore(): void
    {

    }

    function invokeAfter(): void
    {

    }

    public function __invoke(string $method, ...$arguments)
    {
        $class = static::class;
        if (!method_exists($this, $method))
            throw new RuntimeException("Class {$class}::{$method} is not exists");
        $this->reflectClass = Injection::exists("reflect.{$class}") ? Injection::take("reflect.{$class}") : new \ReflectionClass($class);;
        $ref = $this->reflectClass->getMethod($method);
        if (!$ref || !$ref->isPublic() || $ref->isAbstract())
            throw new RuntimeException("Class {$class}::{$method} Cannot be accessed");
        $this->init();
        $currentAnnotationSerial = Injection::getAttributeSerialNum();
        if ($this->attributeSerialNum > 0 && $this->attributeSerialNum != $currentAnnotationSerial)
            Injection::injectWithObject($this, $this->reflectClass, InjectionEnum::PROPERTY);
        $this->attributeSerialNum = $currentAnnotationSerial;

        $result = null;
        $this->errText = '';
        $turnBack = Annotation::handleInvokeAnnotation($class, $ref, $this->data, $arguments, false, false, function () use ($method, &$arguments, &$result) {
            // Business runs INSIDE InterceptorAnnotation::handle's lock (try/finally releases it after this returns).
            $this->invokeBefore();
            $result = call_user_func_array([$this, $method], $arguments);
            $this->invokeAfter();
        });
        if ($turnBack->code != ResponseCode::SUCCESS) {
            $this->resCode = $turnBack->code;
            $this->errText = (string)($turnBack->data['msg'] ?? $turnBack->message);
            $this->result = [];
            return false;
        }
        return $result;
    }
}
