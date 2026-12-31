<?php

namespace App\Http\Controllers\AnnotationTest;

use App\Services\Impl\LockDemo;
use App\Validate\MessageCheck;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Controller;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\GetMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\Group;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\PostMapping;
use Crastlin\LaravelAnnotation\Extra\BaseController;
use Crastlin\LaravelAnnotation\Extra\Validate;
use Crastlin\LaravelAnnotation\Utils\RedisClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

#[Controller]
#[Group('audit')]
class AuditProbeController extends BaseController
{
    #[PostMapping('clear-locks')]
    public function clearLocks(): JsonResponse
    {
        $client = RedisClient::singleton()->getInstance();
        foreach ([LockDemo::WORK_KEY, LockDemo::THROW_KEY, LockDemo::ORDER_KEY] as $key) {
            $client->del($key);
        }
        return response()->json(['ok' => true, 'cleared' => true]);
    }

    #[PostMapping('service-lock')]
    public function serviceLock(Request $request): JsonResponse
    {
        $ms = (int)$request->input('ms', 600);
        $svc = LockDemo::singleton();
        $ret = $svc('lockedProbe', $ms);
        $client = RedisClient::singleton()->getInstance();

        return response()->json([
            'ok' => $ret !== false,
            'code' => $svc->getResCode(),
            'msg' => $svc->getError(),
            'data' => $ret,
            'lockExistsAfter' => !empty($client->get(LockDemo::WORK_KEY)),
        ]);
    }

    #[PostMapping('service-lock-throw')]
    public function serviceLockThrow(): JsonResponse
    {
        $svc = LockDemo::singleton();
        try {
            $svc('throwWork');
            return response()->json(['ok' => true, 'threw' => false]);
        } catch (\Throwable $e) {
            $client = RedisClient::singleton()->getInstance();
            return response()->json([
                'ok' => true,
                'threw' => true,
                'exceptionMsg' => $e->getMessage(),
                'lockExistsAfterCatch' => !empty($client->get(LockDemo::THROW_KEY)),
            ]);
        }
    }

    #[PostMapping('service-lock-order')]
    public function serviceLockOrder(Request $request): JsonResponse
    {
        $client = RedisClient::singleton()->getInstance();
        if ($request->boolean('hold')) {
            $client->set(LockDemo::ORDER_KEY, 'external-holder', ['ex' => 20]);
        }
        $svc = LockDemo::singleton();
        $name = (string)$request->input('name', '');
        $ret = $svc('orderCheck', $name);

        return response()->json([
            'ok' => $ret !== false,
            'code' => $svc->getResCode(),
            'err' => $svc->getError(),
            'data' => $ret,
            'lockValue' => $client->get(LockDemo::ORDER_KEY),
        ]);
    }

    #[PostMapping('service-method-validation')]
    public function serviceMethodValidation(Request $request): JsonResponse
    {
        $svc = LockDemo::singleton();
        $code = (int)$request->input('code', 0);
        $ret = $svc('checkCode', $code);

        return response()->json([
            'ok' => $ret !== false,
            'code' => $svc->getResCode(),
            'err' => $svc->getError(),
            'data' => $ret,
        ]);
    }

    #[GetMapping('validate-contract')]
    public function validateContract(): JsonResponse
    {
        $checks = [];
        $details = [];
        $run = function (string $name, callable $fn) use (&$checks, &$details) {
            try {
                $checks[$name] = $fn() === true;
            } catch (\Throwable $e) {
                $checks[$name] = false;
                $details[$name] = get_class($e) . ': ' . $e->getMessage();
            }
        };

        $run('fails_reflects_rules', fn() => (new Validate(['name' => 'required|min:3']))
            ->setData(['name' => 'ab'])->fails() === true);
        $run('errors_returns_messagebag', fn() => (new Validate(['name' => 'required']))
            ->setData([])->errors() instanceof \Illuminate\Support\MessageBag);
        $run('get_message_bag_matches_errors', function () {
            $v = (new Validate(['name' => 'required']))->setData([]);
            return $v->getMessageBag()->toArray() === $v->errors()->toArray() && $v->getMessageBag()->first() !== '';
        });
        $run('failed_returns_failed_rule_map', function () {
            $v = (new Validate(['name' => 'required']))->setData([]);
            $v->fails();
            $failed = $v->failed();
            return is_array($failed) && isset($failed['name']) && is_array($failed['name']) && !empty($failed['name']);
        });
        $run('set_data_invalidates_previous_result', function () {
            $v = new Validate(['name' => 'required|min:3']);
            $v->setData(['name' => 'x']);
            $firstFail = $v->fails();
            $v->setData(['name' => 'abcd']);
            return $firstFail === true && $v->fails() === false && $v->validated() === ['name' => 'abcd'];
        });
        $run('validated_throws_on_invalid', function () {
            try {
                (new Validate(['name' => 'required']))->setData([])->validated();
                return false;
            } catch (\Illuminate\Validation\ValidationException) {
                return true;
            }
        });
        $run('after_callback_executes', function () {
            $v = (new Validate(['name' => 'required']))->setData(['name' => 'ok']);
            $ret = $v->after(function ($validator) {
                $validator->errors()->add('after_flag', 'after-ran');
            });
            $failed = $v->fails();
            return $ret === $v && $failed === true && $v->errors()->has('after_flag');
        });
        $run('sometimes_conditional_rule_works_and_survives_set_data', function () {
            $v = new Validate(['type' => 'required']);
            $v->sometimes('detail', ['required'], fn($input) => ($input->type ?? null) === 'vip');
            $v->setData(['type' => 'vip']);
            $vipFails = $v->fails();
            $v->setData(['type' => 'normal']);
            return $vipFails === true && $v->fails() === false;
        });
        $run('set_callback_message_before_validation_safe', function () {
            $v2 = new MessageCheck();
            $v2->setCallbackMessage('message', 'fallback-cb-msg');
            $v2->setData(['message' => '']);
            return $v2->fails() === true;
        });
        $run('callback_custom_rule_returns_real_messagebag', function () {
            $v = new MessageCheck();
            $v->setData(['message' => '<script>alert(1)</script>']);
            return $v->fails() === true && $v->errors()->has('message') && $v->failed() !== false;
        });

        return response()->json([
            'ok' => !in_array(false, $checks, true) && count($checks) === 10,
            'checks' => $checks,
            'details' => $details,
        ]);
    }
}
