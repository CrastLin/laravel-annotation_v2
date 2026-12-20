# laravel-annotation User Guide

<p>
<a href="https://packagist.org/packages/crastlin/laravel-annotation_v2"><img src="https://img.shields.io/packagist/v/crastlin/laravel-annotation_v2" alt="Latest Version"></a>
<a href="https://packagist.org/packages/crastlin/laravel-annotation_v2"><img src="https://img.shields.io/packagist/dt/crastlin/laravel-annotation_v2" alt="Downloads"></a>
<img src="https://img.shields.io/badge/php-%3E%3D8.2-blue" alt="PHP >= 8.2">
<img src="https://img.shields.io/badge/laravel-12.0%2B-blue" alt="Laravel >= 12.0">
<a href="https://packagist.org/packages/crastlin/laravel-annotation_v2"><img src="https://img.shields.io/packagist/l/crastlin/laravel-annotation_v2" alt="License"></a>
</p>

> Chinese version: [README.md](README.md)

> PHP 8 introduced native support for [attributes](https://www.php.net/releases/8.0/en), which lets us build faster and more convenient annotation tooling. `laravel-annotation_v2` is built on native attributes and provides routing, menu/permission nodes, interceptors (concurrency locks / validator integration) and dependency injection. It also supports Laravel Octane's long-lived worker mode and adds a Context facade for storing custom data and objects within the request lifecycle, plus hot updates for service injection bindings (useful for invoke-proxy calls).

- **Supported targets**: class, property, constructor, setter method, and parameter.
- **Injection**: supports Laravel `config` injection and `Env` environment-variable injection.
- **Runtime**: works with PHP-FPM and Laravel Octane (RoadRunner / Swoole / FrankenPHP).

### Versions and branches

| Branch | Environment | Repository |
|---|---|---|
| **v2 (this document)** | Laravel 12.0+, PHP ≥ 8.2, PHP-FPM / Octane | [CrastLin/laravel-annotation_v2](https://github.com/CrastLin/laravel-annotation_v2) |
| v1 | Laravel 5.8 + PHP 7.x | [CrastLin/laravel-annotation](https://github.com/CrastLin/laravel-annotation) |
| v1 Demo | Laravel 5.8 + PHP 7.x examples | [CrastLin/laravel-annotation-demo](https://github.com/CrastLin/laravel-annotation-demo) |

## Table of Contents

- [1. Environment and Installation](#1-environment-and-installation)
  - [1.1 Requirements](#11-requirements)
  - [1.2 Install the package](#12-install-the-package)
  - [1.3 Register the service provider](#13-register-the-service-provider)
  - [1.4 Generate config and cache directory](#14-generate-config-and-cache-directory)
- [2. Routing](#2-routing)
  - [2.1 Defining routes](#21-defining-routes)
  - [2.2 Route parameters](#22-route-parameters)
  - [2.3 Route groups](#23-route-groups)
  - [2.4 Resource routes](#24-resource-routes)
  - [2.5 Generating routes](#25-generating-routes)
  - [2.6 Route naming and fallback routes](#26-route-naming-and-fallback-routes)
  - [2.7 Route annotation cheat sheet](#27-route-annotation-cheat-sheet)
- [3. Menu and Permissions](#3-menu-and-permissions)
  - [3.1 Configure the first node](#31-configure-the-first-node)
  - [3.2 Configure parent nodes](#32-configure-parent-nodes)
  - [3.3 Parameter reference](#33-parameter-reference)
  - [3.4 Polymorphic controllers](#34-polymorphic-controllers)
- [4. Interceptors](#4-interceptors)
  - [4.1 Request concurrency lock](#41-request-concurrency-lock)
  - [4.2 SyncLock parameters](#42-synclock-parameters)
  - [4.3 Validators](#43-validators)
  - [4.4 Parameter validation](#44-parameter-validation)
  - [4.5 Validation annotation cheat sheet](#45-validation-annotation-cheat-sheet)
- [5. Dependency Injection](#5-dependency-injection)
  - [5.1 Three approaches](#51-three-approaches)
  - [5.2 Controller injection](#52-controller-injection)
  - [5.3 Custom injection](#53-custom-injection)
  - [5.4 Parameter injection](#54-parameter-injection)
  - [5.5 Custom class injection](#55-custom-class-injection)
  - [5.6 Interface injection](#56-interface-injection)
- [6. Runtime and Compatibility](#6-runtime-and-compatibility)
  - [6.1 Runtime compatibility matrix](#61-runtime-compatibility-matrix)
  - [6.2 Command cheat sheet](#62-command-cheat-sheet)
- [7. Contributing](#7-contributing)
- [8. Important Notice](#8-important-notice)
- [9. FAQ](#9-faq)
- [10. Versions and Upgrades](#10-versions-and-upgrades)

---

## 1. Environment and Installation

### 1.1 Requirements

| Dependency | Version |
|---|---|
| PHP | ≥ 8.2 (≥ 8.3 recommended) |
| Laravel | ≥ 12.0 |
| ext-redis | Optional; required only by `#[SyncLock]`, `#[SyncLockByToken]` and the built-in Redis client |

### 1.2 Install the package

```shell
composer require crastlin/laravel-annotation_v2:v2.0.8beta
```

> Tip: you can also declare it in `composer.json`'s `require` section: `"crastlin/laravel-annotation_v2": "v2.0.8beta"`.

After installation, run `php artisan annotation:version` to confirm the installed version (`--json` prints structured information).

### 1.3 Register the service provider

Register `AnnotationProvider` in `bootstrap/providers.php`:

```php
<?php

use App\Providers\AppServiceProvider;
use Crastlin\LaravelAnnotation\AnnotationProvider;

return [
    AppServiceProvider::class,
    AnnotationProvider::class,
];
```

### 1.4 Generate config and cache directory

Generate the annotation config file `config/annotation.php`:

```shell
sudo -u www php artisan annotation:config
```

> Notes:
> - Depending on the features used, the package generates cache files at runtime for speed. The cache root is defined by `annotation_path` in `config/annotation.php`, defaulting to the `data` directory at the project root. **Create it in advance and grant read/write permissions.**
> - Each config option is described in the relevant feature section below.

---

## 2. Routing

### 2.1 Defining routes

Annotate a controller method to create a route quickly (the class must be annotated with `#[Controller]`, otherwise it is skipped during scanning):

```php
namespace App\Http\Controllers\Portal;

use Crastlin\LaravelAnnotation\Annotation\Attributes\Controller;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route;

#[Controller]
class IndexController extends \Illuminate\Routing\Controller
{
    #[Route("index")]
    function home()
    {
        // todo
    }
}
```

The annotation above generates a route file under `/data/routes`:

```php
Route::controller(App\Http\Controllers\Portal\IndexController::class)->group(function () {
    Route::any('index', 'App\\Http\\Controllers\\Portal\\IndexController@home')->name('index');
});
```

By default a `Route` annotation accepts any HTTP method. Use the `method` parameter to restrict it:

```php
namespace App\Http\Controllers\Portal;

use Crastlin\LaravelAnnotation\Annotation\Attributes\Controller;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route;
use Crastlin\LaravelAnnotation\Enum\Method;

#[Controller]
class IndexController extends \Illuminate\Routing\Controller
{
    #[Route("index", method: Method::POST)]
    function home()
    {
        // todo
    }
}
```

Or simply use `PostMapping`:

```php
#[Controller]
class IndexController extends \Illuminate\Routing\Controller
{
    #[PostMapping("index")]
    function home()
    {
        // todo
    }
}
```

This restricts the route to POST only; the generated route file is:

```php
Route::controller(App\Http\Controllers\Portal\IndexController::class)->group(function () {
    Route::post('index', 'App\\Http\\Controllers\\Portal\\IndexController@home')->name('index');
});
```

### 2.2 Route parameters

| Parameter | Type | Description |
|---|---|---|
| `path` | string | Route path. If omitted, it is generated from the `Controllers` directory hierarchy, e.g. `/Portal/Index/home` |
| `method` | `Enum\Method` | Restricts the request method (POST / GET / REQUEST, etc.). Defaults to `any`. Supported values are in `Enum\Method` |
| `methods` | `Method[]` | Array of methods to allow multiple request types |
| `name` | string | Route name |
| `where` | array | Route constraints, e.g. with `path` set to `/index/{id}` use `['id' => '[0-9]+']`. More conditional route attributes live in `Annotation/Attributes/Route` (including `Where`) |

> For more route attributes, see the implementations of the `Router` interface, including `PostMapping` / `GetMapping` / `AnyMapping`, etc.

### 2.3 Route groups

Use the `Group` attribute to group routes:

```php
#[Group("api")]
#[Controller]
class IndexController extends \Illuminate\Routing\Controller
{
    #[PostMapping("index")]
    function home()
    {
        // todo
    }

    #[PostMapping("article")]
    function news()
    {
        // todo
    }
}
```

Generated routes:

```php
Route::prefix('api')
    ->controller(App\Http\Controllers\Portal\IndexController::class)->group(function () {
        Route::post('index', 'App\\Http\\Controllers\\Portal\\IndexController@home')->name('api.home');
        Route::post('article', 'App\\Http\\Controllers\\Portal\\IndexController@news')->name('api.news');
    });
```

Resulting URLs: `/api/index` and `/api/article`.

**Using route middleware:**

```php
#[Group("api", middleware: "checker")]
#[Controller]
class IndexController extends \Illuminate\Routing\Controller
{
    #[PostMapping("index")]
    function home()
    {
        // todo
    }

    #[PostMapping("article")]
    function news()
    {
        // todo
    }
}

// Register the middleware mapping in App\Http\Kernel.php's $routeMiddleware
protected $routeMiddleware = [
    'checker' => \App\Http\Middleware\Checker::class,
];
```

Generated route config:

```php
Route::prefix('api')
    ->middleware(array(
        0 => 'checker',
    ))
    ->controller(App\Http\Controllers\Portal\IndexController::class)->group(function () {
        Route::post('index', 'App\\Http\\Controllers\\Portal\\IndexController@home')->name('api.home');
        Route::post('article', 'App\\Http\\Controllers\\Portal\\IndexController@news')->name('api.news');
    });
```

> Middleware can also be bound via the `Middleware` attribute. It accepts a middleware class or an array of classes:

```php
#[Group("api")]
#[Middleware([\App\Http\Middleware\Check::class, \App\Http\Middleware\ParamFilter::class])]
#[Controller]
class IndexController extends \Illuminate\Routing\Controller
{
    #[PostMapping("index")]
    function home()
    {
        // todo
    }
}
```

**Binding a domain** can be done via `Group`'s `domain` parameter or the `Domain` attribute:

```php
#[Group("api", middleware: "checker")]
#[Domain("xxx.com")]
#[Controller]
class IndexController extends \Illuminate\Routing\Controller
{
    #[PostMapping("index")]
    function home()
    {
        // todo
    }
}
```

> Tip: `Group` works on both classes and methods and can be combined with `Domain` / `Middleware`. You can also configure `root_group` under the `route` section in `config/annotation.php` to build module-based groups.

**Root route group** (not grouped by default) format:

```php
return [
    'route' => [
        // ...
        'root_group' => [
            // User module
            'User'  => ['prefix' => 'user',  'domain' => 'user.xxx.com',  'middleware' => 'user.check'],
            // Admin module
            'Admin' => ['prefix' => 'admin', 'domain' => 'admin.xxx.com', 'middleware' => 'admin.check'],
        ],
        // ... more modules
    ],
];
```

### 2.4 Resource routes

> Resource routes (RESTful API) register a set of routes using fixed request methods and route parameter conventions. Use the `ResourceMapping` / `ApiResourceMapping` attributes to generate a group of resource routes and implement `Crastlin\LaravelAnnotation\Extra\ResourceInterface` to scaffold the methods.

```php
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\ResourceMapping;
use Crastlin\LaravelAnnotation\Extra\ResourceInterface;

#[ResourceMapping("product")]
#[Controller]
class IndexController extends \Illuminate\Routing\Controller implements ResourceInterface
{
    function index()
    {
        var_dump("=== is index cate ===");
    }

    function create()
    {
        var_dump("=== is create cate ===");
    }

    function store()
    {
        var_dump("=== is store cate ===");
    }

    function show(int $id)
    {
        var_dump("=== is show cate {$id} ===");
    }

    function edit(int $id)
    {
        var_dump("=== is edit cate {$id} ===");
    }

    function update(int $id)
    {
        var_dump("=== is update cate {$id} ===");
    }

    function destroy(int $id)
    {
        var_dump("=== is destroy cate {$id} ===");
    }
}
```

> Resource routes also inherit class-level `#[Group]` / `#[Prefix]` / `#[Domain]` / `#[Middleware]` settings (`prefix`, `domain`, `middleware`) as of v2.0.8beta. Unlike Laravel's native `RouteRegistrar::resource()`, the class-level `prefix` here is **concatenated into the resource URI** (e.g. `#[Group("api")]` + `#[ResourceMapping("product")]` generates `Route::resource('api/product', ...)`); `domain` / `middleware` are attached as chained calls.

### 2.5 Generating routes

The auto-generation switch can be changed in `config/annotation.php` (`route` → `auto_create_case`); it is enabled in development by default. You can also generate routes manually:

```shell
sudo -u www php artisan annotation:route
```

> Tip: configure a hook in production to regenerate routes after each release.

### 2.6 Route naming and fallback routes

The `name` parameter of `#[XxxMapping]` sets the route name explicitly; when omitted, the name is derived from the resolved path (keeping module/prefix segments):

```php
#[Controller]
class UserController
{
    #[GetMapping('profile', name: 'user.profile')]
    function profile()
    {
        // route('user.profile')
    }

    // Fallback: emits Route::fallback(...) outside all controller groups
    #[Fallback(name: 'fallback')]
    function notFound()
    {
        return response()->json(['code' => 404, 'msg' => 'Not Found'], 404);
    }
}
```

> Tip (fixed in v2.0.8beta): `Fallback` is now **globally unique** — only the first `Route::fallback()` across all modules is registered, written to `data/routes/GlobalFallback/route.php`; when multiple fallbacks exist, a duplicate `name` is reported via `error_log`. Other route attributes on the same method are ignored; single-route and resource controllers do not take part in fallback collection.

### 2.7 Route annotation cheat sheet

> Route attributes require `#[Controller]` on the class; resource routes add `#[ResourceMapping]` / `#[ApiResourceMapping]`. A method without a route attribute produces no route.

**By HTTP method (method level)**

| Attribute | Generates | Notes |
|---|---|---|
| `#[GetMapping]` | `Route::get()` | Read |
| `#[PostMapping]` | `Route::post()` | Submit |
| `#[PutMapping]` | `Route::put()` | Full update |
| `#[PatchMapping]` | `Route::patch()` | Partial update |
| `#[DeleteMapping]` | `Route::delete()` | Delete |
| `#[OptionsMapping]` | `Route::options()` | Preflight |
| `#[AnyMapping]` | `Route::any()` | Any verb |
| `#[RequestMapping]` | `Route::match(['GET','POST'], ...)` | Fixed GET + POST; constructor takes only `path` and `name` |
| `#[MatchMapping]` | `Route::match([...])` | First argument is a `Method` array, then `path` and `name` |
| `#[Route]` | Chosen by `method` / `methods` | Generic form; `method` defaults to `Method::ANY`, non-empty `methods` switches to `match` |

**Class-level grouping and route properties**

| Attribute | Target | Notes |
|---|---|---|
| `#[Controller]` | Class | Marks an annotation controller for scanning |
| `#[Group(prefix, middleware, domain)]` | Class | Prefix + middleware + domain group |
| `#[Prefix('admin')]` | Class | Path prefix only |
| `#[Domain('api.example.com')]` | Class | Binds the route to a domain |
| `#[Middleware('auth')]` | Class | Appends route middleware; arrays supported |
| `#[ResourceMapping]` / `#[ApiResourceMapping]` | Class | Resource routes (`resource` / `apiResource`) |

**Parameter constraints (standalone route attributes, `path` required)**

| Attribute | Generates |
|---|---|
| `#[RouteWhere('user/{id}', ['id' => '\d+'])]` | `Route::post('user/{id}')->where(['id' => '\d+'])` |
| `#[RouteWhereIn('user/{id}', 'id', '1,2,3')]` | `Route::post('user/{id}')->whereIn(['id'], ['1','2','3'])` |
| `#[RouteWhereAlpha('user/{nick}', keys: 'nick')]` | `Route::post('user/{nick}')->whereAlpha(['nick'])` |
| `#[RouteWhereAlphaNum]` / `#[RouteWhereNumeric]` / `#[RouteWhereUuid]` | Also emit `Route::post(...)` and append `whereAlphaNum` / `whereNumeric` / `whereUuid`; `keys` defaults to `*` (all parameters) |

> These attributes are route definitions themselves (default `Method::POST`) and accept `method:` and `name:`; the generic `#[Route]` can also constrain via `where:`. Do not combine them with `#[GetMapping]` and friends on the same method.

**Fallback and naming**

| Attribute / parameter | Notes |
|---|---|
| `#[Fallback]` / `#[Fallback(name: 'fallback')]` | Globally unique fallback emitting `Route::fallback()` into `GlobalFallback/route.php` |
| `name:` parameter | Explicit route name; derived from the final path when omitted |

> Conventions and limits:
> - When `path` is omitted it is built from `controller directory / method name`; when `name` is omitted it is built from the final path (module and prefix included).
> - `#[Fallback]` is globally unique — only the first one wins and is written to `GlobalFallback/route.php`; duplicate `name` triggers a warning; other route attributes on that method are ignored; single/resource controllers are skipped.
> - A method-level `#[Group]` prefix is prepended before class-level prefixes; keep that in mind when reading names and paths (see section 6).

---

## 3. Menu and Permissions

> Admin panels often need feature menus and role/permission assignment. With annotations you define the menu tree and permission nodes at development time — no tedious database inserts. Run the generator to persist them, which makes environment switching and migration easy.

### 3.1 Configure the first node

Use `Tree` to define a root node and `Node` to define child nodes:

```php
#[Tree("Home")]
#[Controller]
class IndexController
{
    #[Node("Data")]
    #[PostMapping("data_list")]
    function dataList()
    {
        // todo
    }

    #[Node("News")]
    #[PostMapping("articles")]
    function newsList()
    {
        // todo
    }
}
```

Generate nodes:

```shell
sudo -u www php artisan annotation:node
```

On first use, create the `node` table first:

```shell
sudo -u www php artisan annotation:node_store
```

The resulting node structure:

```text
- Home
    - Data
    - News
    - ...
```

> Tip: each controller can be a root node; all methods within it are children of that root node by default.

### 3.2 Configure parent nodes

Use the `parent` parameter to define a custom parent:

```php
#[Tree("Home")]
#[Controller]
class IndexController extends \Illuminate\Routing\Controller
{
    #[Node("Data")]
    #[PostMapping("data")]
    function dataList()
    {
        // todo
    }

    #[Node(name: "Data Detail", parent: "dataList")]
    #[PostMapping]
    function detail()
    {
        // todo
    }

    #[Node("News")]
    #[PostMapping("articles")]
    function newsList()
    {
        // todo
    }

    #[Node("News Detail", parent: "newsList")]
    #[PostMapping("article")]
    function news()
    {
        // todo
    }
}
```

The resulting node structure:

```text
- Home
    - Data
        - Data Detail
    - News
        - News Detail
    - ...
```

### 3.3 Parameter reference

**Shared parameters for `Tree` / `Node`:**

| Parameter | Description |
|---|---|
| `name` | Node name, used for permission-node display and front-end menu labels |
| `sort` | Menu ordering when multiple root (relative) nodes exist; defaults to generation order |
| `isMenuNode` | Whether the node is a menu (front-end menu display). `Tree` defaults to a menu node; `Node` is hidden by default |
| `isAuthNode` | Whether the node requires permission checks. `Tree` defaults to no check; `Node` requires authentication by default |
| `preNamedSubMethods` | Method names that need a name prefix, comma-separated. For polymorphic controllers whose methods are defined in a parent class, set this on the child's `Tree` to prefix parent methods with the child's name |
| `virtualNode` | Virtual node method name for the root node; default `defaultPage` |
| `checkMode` | Check mode. In strict mode (`NodeMode::STRICT_MODE`), generation verifies that every method in the controller has a `Node` attribute, otherwise it throws `AnnotationException` |

**`Node`-only parameters:**

| Parameter | Description |
|---|---|
| `parent` | Parent node name; defaults to the controller's `virtualNode`. If the parent is in another controller, use `{controller}/{action}` (e.g. `parent: "User/index"`); for cross-module use `{prefix}/{controller}/{action}` (e.g. `parent: "portal/User/index"`) |
| `code` | Node category for logging and button-level permissions. `code` is an `Enum`; options are in `Crastlin\LaravelAnnotation\Enum\NodeCode` |
| `icon` | Front-end main-menu icon, typically a style name or icon URL |
| `remark` | Node remark, shown during role authorization |
| `ignore` | Skip this node when set to `true` |
| `delete` | Delete this node's permission record (for deprecated methods) |
| `component` | Component name for referencing a page in a Vue front-end |

> Tip: after generating nodes, renaming a method leaves an orphan node that cannot be removed automatically. Finalize method names before generating, otherwise you must truncate the `node` table and regenerate.

### 3.4 Polymorphic controllers

```php
#[Tree("Zoo")]
abstract class Animal extends \Illuminate\Routing\Controller
{
    #[Node("Home", isMenuNode: true)]
    #[PostMapping]
    function index()
    {
        // todo
    }

    #[Node("Opening Hours", isMenuNode: true)]
    #[PostMapping]
    function schedule()
    {
        // todo
    }
}

#[Tree("Giraffe", preNamedSubMethods: "index,schedule")]
#[Controller]
class GiraffeController extends Animal
{
}

#[Tree("Tiger", preNamedSubMethods: "index,schedule")]
#[Controller]
class TigerController extends Animal
{
}
```

The two controllers generate nodes named: Giraffe Home, Giraffe Opening Hours, Tiger Home, Tiger Opening Hours.

---

## 4. Interceptors

### 4.1 Request concurrency lock

> When the same request (global / per-user / per-project, etc.) must be serialized, annotate the controller method with `SyncLock`. `SyncLock` uses Redis `SET`; the Redis config defaults to Laravel's `env` settings and can be customized in the generated `config/annotation.php`.

#### Using the `SyncLock` attribute

```php
#[Tree("Home")]
#[Controller]
class IndexController extends \Illuminate\Routing\Controller
{
    #[Node("Data")]
    #[PostMapping("data_list")]
    function dataList()
    {
        // todo
    }

    #[Node("News")]
    #[PostMapping("articles")]
    function newsList()
    {
        // todo
    }

    #[SyncLock(suffix: "{post.id}")]
    #[Node("Update", parent: "newsList")]
    #[PostMapping]
    function updateNews()
    {
        // todo
    }
}
```

When concurrent requests share the same `id`, `updateNews` responds with an "updating in progress" message.

### 4.2 SyncLock parameters

| Parameter | Description |
|---|---|
| `expire` | Lock TTL; the lock is released automatically after it expires. If an exception is unhandled or `once: true` is set, the lock is released after one lock cycle |
| `name` | Lock name; defaults to `{module}_{controller}_{method}` |
| `once` | Allow only one request within the TTL; the lock is not released automatically after the request completes |
| `code` | Response code when access is blocked by the lock. Common codes are in `Extra/ResponseCode`; you may also implement a custom enum via `Extra/ResponseCodeEnum` |
| `msg` | Error message returned when access is blocked by the lock |
| `response` | Custom response payload (array), returned as JSON |
| `prefix` | Custom lock key prefix |
| `suffix` | Custom lock-name suffix. Use braces to pull request variables, e.g. `{post.id}` for a POST `id`. Supported request sources: `input` / `get` / `post` / `header` / `query` / `date` |
| `suffixes` | Composite suffix, allowing multiple suffixes or request variables |

> To limit concurrency per login identity, use `SyncLockByToken`. Its `suffix` can be passed as a parameter or configured via `interceptor` → `lock` → `token` in `config/annotation.php`, defaulting to `{header.token}`.

### 4.3 Validators

#### 4.3.1 Quick validation with the `Validation` attribute

```php
#[Controller]
class IndexController extends \Illuminate\Routing\Controller
{
    #[Validation(field: "message", rule: "required", attribute: "message", message: ":attribute is required")]
    #[PostMapping("submitMsg")]
    function saveMessage()
    {
        // todo
    }
}
```

The annotation above is equivalent to:

```php
namespace App\Http\Controllers\Portal;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

#[Controller]
class IndexController extends \Illuminate\Routing\Controller
{
    #[PostMapping("submitMsg")]
    function saveMessage(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'message' => 'required',
        ], [
            'message.required' => ':attribute is required',
        ], [
            'message' => 'message',
        ]);
        if ($validator->fails())
            return ['code' => 500, 'msg' => $validator->errors()->first()];

        // todo
    }
}
```

#### 4.3.2 Multiple conditions

```php
#[Controller]
class IndexController extends \Illuminate\Routing\Controller
{
    #[Validation(rules: [
        "username" => ["required", "alpha_dash"],
        "message"  => ["required"],
    ], messages: [
        'username.required'   => ":attribute is required",
        'username.alpha_dash' => ":attribute may only contain letters, numbers and underscores",
        'message.required'    => ":attribute is required",
    ], attributes: [
        "username" => "username",
        "message"  => "message",
    ])]
    #[PostMapping("submitMsg")]
    function saveMessage()
    {
        // todo
    }
}
```

#### 4.3.3 Creating a validator class

> A validator class must extend `Crastlin\LaravelAnnotation\Extra\Validate`. The base class already implements many helpers and adds a `callback` validator for custom checks.

Create a `Validate` directory under `app` and a `MessageCheck` class:

```php
namespace App\Validate;

use Crastlin\LaravelAnnotation\Extra\Validate;

class MessageCheck extends Validate
{
    protected array $rules = [
        "username" => ["required", "alpha_dash"],
        "message"  => 'required|callback:checkSafeTags',
    ];

    protected array $attributes = [
        "username" => "username",
        "message"  => "message",
    ];

    protected function checkSafeTags(): bool
    {
        if (str_contains($this->data['message'], '<script'))
            return false;
        return true;
    }
}
```

> The `Validate` base class includes most error message templates, saving you from redefining them.

In the controller, set the `class` parameter to `\App\Validate\MessageCheck::class`:

```php
namespace App\Http\Controllers\Portal;

use Crastlin\LaravelAnnotation\Extra\Validate;

#[Controller]
class IndexController extends \Illuminate\Routing\Controller
{
    #[Validation(class: \App\Validate\MessageCheck::class)]
    #[PostMapping("submitMsg")]
    function saveMessage()
    {
        // todo
    }
}
```

Which is equivalent to:

```php
namespace App\Http\Controllers\Portal;

use Crastlin\LaravelAnnotation\Extra\Validate;

#[Controller]
class IndexController extends \Illuminate\Routing\Controller
{
    #[PostMapping("submitMsg")]
    function saveMessage(Request $request)
    {
        $validate = Validate::make(\App\Validate\MessageCheck::class, $request->all());
        if ($validate->fails())
            return ['code' => 500, 'msg' => $validate->errors()->first()];

        // todo
    }
}
```

You can also use an anonymous class extending `Validate`:

```php
namespace App\Http\Controllers\Portal;

use Crastlin\LaravelAnnotation\Extra\Validate;

#[Controller]
class IndexController extends \Illuminate\Routing\Controller
{
    #[PostMapping("submitMsg")]
    function saveMessage(Request $request)
    {
        $validate = new class extends Validate {
            protected array $rules = [
                "username" => ["required", "alpha_dash"],
                "message"  => 'required|callback:checkSafeTags',
            ];

            protected array $attributes = [
                "username" => "username",
                "message"  => "message",
            ];

            protected function checkSafeTags(): bool
            {
                if (str_contains($this->data['message'], '<script'))
                    return false;
                return true;
            }
        };
        $validator = $validate->setData($request->all())->validate();
        if ($validator->fails())
            return ['code' => 500, 'msg' => $validator->errors()->first()];

        // todo
    }
}
```

#### 4.3.4 Standalone validator attributes

> Attribute classes live in `Crastlin\LaravelAnnotation\Annotation\Attributes\Validation`.

```php
namespace App\Http\Controllers\Portal;

use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation\Required;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation\Regex;

#[Controller]
class IndexController extends \Illuminate\Routing\Controller
{
    #[Required("username", attribute: "username")]
    #[Regex("username", ruleValue: "~^\w+$~", attribute: "username")]
    #[Required("message", attribute: "message")]
    #[PostMapping("submitMsg")]
    function saveMessage()
    {
        // todo
    }
}
```

Which is equivalent to:

```php
namespace App\Http\Controllers\Portal;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

#[Controller]
class IndexController extends \Illuminate\Routing\Controller
{
    #[PostMapping("submitMsg")]
    function saveMessage(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'username' => ['required', 'regex:~^\w+$~'],
            'message'  => 'required',
        ], [
            'required'       => ':attribute is required',
            'username.regex' => ':attribute format is invalid',
        ], [
            'username' => 'username',
            'message'  => 'message',
        ]);
        if ($validator->fails())
            return ['code' => 500, 'msg' => $validator->errors()->first()];

        // todo
    }
}
```

### 4.4 Parameter validation

> Unlike method validator attributes, parameter validation attributes rely on the `InvokeTrait` in `Crastlin\LaravelAnnotation\Extra\BaseController`, which also powers the dependency injection and custom-class validation described later.

```php
namespace App\Http\Controllers\Portal;

use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation\Between;
use Crastlin\LaravelAnnotation\Extra\BaseController;

#[Controller]
class IndexController extends BaseController
{
    #[PostMapping("submitMsg/{id}")]
    function saveMessage(#[Between(ruleValue: "1,2")] int $id)
    {
        // todo
    }
}
```

The annotation above validates that the request `id` is between 1 and 2.

> Tip: like method validators, multiple parameter validators can be combined (e.g. `#[Required]` plus `#[Numeric]`).

### 4.5 Validation annotation cheat sheet

> All classes live in `Crastlin\LaravelAnnotation\Annotation\Attributes\Validation`, may be applied to a method or a parameter, and may be stacked. Shared constructor arguments: `field`, `attribute`, `message`, `ruleValue`.

| Category | Attributes |
|---|---|
| Required and presence | `Required`, `RequiredIf`, `RequiredUnless`, `RequiredWith`, `RequiredWithAll`, `RequiredWithout`, `RequiredWithoutAll`, `RequiredArrayKeys`, `Filled`, `Present`, `Nullable` |
| Types | `Integer`, `Numeric`, `Boolean`, `IsArray`, `IsDate`, `Json`, `File`, `Image`, `Enum` |
| Numeric and length | `Between`, `Digits`, `DigitsBetween`, `Gt`, `Gte`, `Lt`, `Lte`, `Max`, `Min`, `MultipleOf`, `Size` |
| Date and time | `After`, `AfterOrEqual`, `Before`, `BeforeOrEqual`, `DateEquals`, `DateFormat` |
| Format and network | `Alpha`, `AlphaDash`, `AlphaNum`, `Email`, `Regex`, `NotRegex`, `StartsWith`, `ActiveUrl`, `Url`, `Uuid`, `Ip`, `Ipv4`, `Ipv6`, `MacAddress`, `Timezone` |
| Collections and uniqueness | `In`, `NotIn`, `InArray`, `Distinct` |
| Database | `Exists`, `Unique`, `CurrentPassword` |
| Files | `Mimes`, `Mimetypes`, `Dimensions` |
| Conditional and mutual exclusion | `Same`, `Different`, `Confirmed`, `Accepted`, `AcceptedIf`, `Declined`, `DeclinedIf`, `Prohibited`, `ProhibitedIf`, `ProhibitedUnless`, `Prohibits`, `Exclude`, `ExcludeIf`, `ExcludeUnless`, `ExcludeWithout` |
| Chinese localization | `SimpleChinese`, `SimpleChineseAlpha`, `SimpleChineseAlphaDash`, `SimpleChineseAlphaNum`, `IdCard`, `Mobile`, `MobileInternational` |

```php
#[PostMapping('user/{id}')]
function update(
    #[Required] #[Numeric] int $id,
    #[RequiredIf(field: 'type', ruleValue: '2')] string $company,
    #[In(ruleValue: 'a,b,c')] string $channel,
) {
    // todo
}
```

> `#[Between]` follows Laravel's numeric `between` semantics; use `#[DigitsBetween]` to limit digit count. The method-level `#[Validation]` attribute mounts a custom validator class — see 4.3.

---

## 5. Dependency Injection

### 5.1 Three approaches

1. **Controller injection**: the controller extends `Crastlin\LaravelAnnotation\Extra\BaseController`.
2. **Custom class injection**: the class uses `InvokeTrait` and forwards calls through an invoke proxy (the `__invoke` magic method).
3. **Interface injection**: define a `Service` interface and an `Impl` implementation; an anonymous proxy provides lazy loading with better performance (**recommended**).

> **Tip: `InvokeTrait` already provides common members: request data `data`, response code `resCode`, error text `errText`, result `result`, and their getters. Using the unified boolean return and response standard improves productivity and consistency and reduces bugs — highly recommended.**

### 5.2 Controller injection

The following example demonstrates `env injection`, `config injection` and `request parameter injection`:

```php
namespace App\Http\Controllers\Portal;

use Crastlin\LaravelAnnotation\Annotation\Attributes\Env;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Value;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Input\All;
use Crastlin\LaravelAnnotation\Extra\BaseController;

#[Controller]
class IndexController extends BaseController
{
    // Environment variable injection
    #[Env("APP_ENV")]
    protected string $env;

    // Config injection
    #[Value("app.debug")]
    protected bool $debug;

    // Request parameter injection; also supports Input / Get / Post / Query, etc.
    #[All]
    protected array $params;

    #[PostMapping("submitMsg/{id}")]
    function saveMessage()
    {
        // todo
    }
}
```

### 5.3 Custom injection

First bind data into the container (the example binds it in middleware):

```php
namespace App\Http\Middleware;

use Crastlin\LaravelAnnotation\Facades\Injection;
use Closure;
use Illuminate\Http\Request;

class TokenCheck
{
    function handle(Request $request, Closure $next)
    {
        Injection::bind('params', $request->all());
        Injection::bind('header.token', $request->header("token"));

        return $next($request);
    }
}
```

Then inject it in the controller using `Autowired` or `Inject` with a name:

```php
namespace App\Http\Controllers\Portal;

use Crastlin\LaravelAnnotation\Annotation\Attributes\Autowired;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Inject;
use Crastlin\LaravelAnnotation\Extra\BaseController;

#[Controller]
class IndexController extends BaseController
{
    #[Autowired]
    protected array $params;

    #[Inject("header.token")]
    protected string $token;

    #[PostMapping("submitMsg/{id}")]
    function saveMessage()
    {
        // todo
    }
}
```

### 5.4 Parameter injection

```php
namespace App\Http\Controllers\Portal;

use Crastlin\LaravelAnnotation\Annotation\Attributes\Autowired;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Inject;
use Crastlin\LaravelAnnotation\Extra\BaseController;

#[Controller]
class IndexController extends BaseController
{
    #[PostMapping("submitMsg/{id}")]
    function saveMessage(#[Autowired] array $params, #[Inject("header.token")] string $token)
    {
        // todo
    }
}
```

### 5.5 Custom class injection

**1) Fetch and bind the user object in middleware:**

```php
namespace App\Http\Middleware;

use Crastlin\LaravelAnnotation\Facades\Injection;
use Closure;
use Illuminate\Http\Request;

class TokenCheck
{
    function handle(Request $request, Closure $next)
    {
        Injection::bind('params', $request->all());
        $token = $request->header("token");
        Injection::bind('header.token', $token);
        $userId = TokenAuth::getUserId($token);
        $user = User::find($userId);
        if (!$user)
            return response()->json(['code' => 400, 'msg' => 'User not found']);

        Injection::bind('model.user', $user);

        return $next($request);
    }
}
```

**2) Create the custom class `app/Service/UserService.php` using `InvokeTrait`:**

```php
namespace App\Service;

use App\Model\User;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Autowired;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Inject;
use Crastlin\LaravelAnnotation\Extra\ResponseCode;
use Crastlin\LaravelAnnotation\Utils\Traits\InvokeTrait;
use Crastlin\LaravelAnnotation\Utils\Traits\SingletonTrait;

class UserService
{
    use SingletonTrait, InvokeTrait;

    #[Inject("model.user")]
    protected ?User $user;

    function updateAvatar(#[Autowired] string $avatar): bool
    {
        $this->user->avatar = $avatar;
        $this->user->save();

        $this->resCode = ResponseCode::SUCCESS;
        return true;
    }
}
```

**3) Call it from the controller:**

```php
namespace App\Http\Controllers\Portal;

use App\Service\UserService;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Autowired;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation\Numeric;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation\Required;
use Crastlin\LaravelAnnotation\Extra\BaseController;

#[Controller]
class UserController extends BaseController
{
    #[Autowired]
    protected array $params;

    #[Required("user_id")]
    #[Numeric("user_id")]
    #[PostMapping("updateAvatar")]
    function updateAvatar()
    {
        return $this->callService(UserService::class, 'updateAvatar');
    }
}
```

> In the example above, the injection rule for `updateAvatar`'s `$avatar` parameter is: custom bound data > request parameter (form or JSON) field `avatar`.

### 5.6 Interface injection

> Define a `Service` interface and an `Impl` implementation before using interface injection.

**1) Define the service interface `app/Service/UserService.php`:**

```php
namespace App\Service;

use Crastlin\LaravelAnnotation\Extra\BaseService;

/**
 * @mixin \App\Service\Impl\User
 */
interface UserService extends BaseService
{
    function updateAvatar(string $avatar = ''): bool;
}
```

**2) Create the implementation `app/Service/Impl/User.php` annotated with `Service`:**

```php
namespace App\Service\Impl;

use App\Model\User as UserModel;
use App\Service\UserService;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Autowired;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Inject;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Service;
use Crastlin\LaravelAnnotation\Extra\BaseImplement;
use Crastlin\LaravelAnnotation\Extra\ResponseCode;

#[Service]
class User extends BaseImplement implements UserService
{
    #[Inject("model.user")]
    protected ?UserModel $user;

    function updateAvatar(#[Autowired] string $avatar = ''): bool
    {
        $this->user->avatar = $avatar;
        $this->user->save();

        $this->resCode = ResponseCode::SUCCESS;
        return true;
    }

    function myOrders(): bool
    {
        // todo
        return true;
    }
}
```

**3) Call it from the controller layer:**

```php
namespace App\Http\Controllers\Portal;

use App\Service\UserService;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Autowired;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation\Numeric;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation\Required;
use Crastlin\LaravelAnnotation\Extra\BaseController;

#[Controller]
class UserController extends BaseController
{
    #[Autowired]
    protected UserService $userService;

    #[Required("user_id")]
    #[Numeric("user_id")]
    #[PostMapping("updateAvatar")]
    function updateAvatar()
    {
        if (!$this->userService->updateAvatar()) {
            var_dump($this->userService->getError());
            var_dump($this->userService->getResCode());
        } else {
            var_dump($this->userService->getResult());
        }
    }
}
```

To specify a concrete implementation, use the `Qualifier` attribute:

```php
namespace App\Http\Controllers\Portal;

use App\Service\UserService;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Autowired;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Qualifier;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation\Numeric;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation\Required;
use Crastlin\LaravelAnnotation\Extra\BaseController;

#[Controller]
class UserController extends BaseController
{
    #[Autowired]
    #[Qualifier(\App\Service\Impl\User::class)]
    protected UserService $userService;

    #[Required("user_id")]
    #[Numeric("user_id")]
    #[PostMapping("updateAvatar")]
    function updateAvatar()
    {
        if (!$this->userService->updateAvatar()) {
            var_dump($this->userService->getError());
            var_dump($this->userService->getResCode());
        } else {
            var_dump($this->userService->getResult());
        }
    }
}
```

> Tip: interface-type injection only works with the `Autowired` attribute, and the implementation must be annotated with `Service` or it will be excluded. `Qualifier` accepts a class name or a fully-qualified namespace. In non-factory mode, the service interface does not need to declare methods — adding `@mixin \App\Service\Impl\User` lets the IDE auto-complete calls.

---

## 6. Runtime and Compatibility

- **PHP-FPM**: deploy as usual. Generated annotation caches live under `annotation_path` (default `data`).
- **Laravel Octane**: supports RoadRunner / Swoole / FrankenPHP via `php artisan octane:start --server=<driver>` (`--server` accepts `roadrunner` / `swoole` / `frankenphp`; defaults to the `server` value in `config/octane.php`). The `data` directory must be writable. Annotation and route caches are loaded when workers boot. Startup examples:
  ```shell
  php artisan octane:start --server=swoole --host=0.0.0.0 --port=8000 --workers=4 --task-workers=2
  php artisan octane:start --server=frankenphp --host=0.0.0.0 --port=8000 --workers=4
  php artisan octane:start --server=roadrunner --host=0.0.0.0 --port=8000
  ```
  > Swoole requires `ext-swoole` (or `openswoole`, supported since v2.0.8beta); FrankenPHP requires the `frankenphp` executable or Octane's `frankenphp` driver. Both are long-lived workers — restart the worker after changing annotations to reload the caches.
- **Config caching**: after `php artisan config:cache`, the `#[Env]` attribute falls back to the corresponding `config` value when `env()` returns null (e.g. `APP_ENV` → `config('app.env')`), so make sure the value is declared in `config/*.php`.
- **Force rebuild**: if annotation changes do not take effect, run `php artisan annotation:route` to regenerate, and clear the `data/routes` directory if needed.
- **Cache maintenance**: `php artisan annotation:clear` removes the generated `routes / proxies / inject / nodes` directories (`--dry-run` lists them) and, since v2.0.8beta, also calls `route:clear` to clear Laravel's compiled route cache, avoiding stale routes after a "clear + route" cycle; `php artisan annotation:verify` rebuilds into a temporary directory and fails when the on-disk cache is stale, which makes it suitable for CI.
- **Cache freshness**: route caches are validated by `mtime + md5_file`, and resource routes validate their controller too, so same-second edits no longer keep a stale cache.
- **Injection type conversion**: with `inject.auto_conversion_type` enabled in `config/annotation.php`, mismatched values are converted automatically; since v2.0.8beta the `gettype()` result is normalized (`integer`→`int`, `double`→`float`, `boolean`→`bool`, `NULL`→`null`) before comparison, so `int` / `float` / `bool` values are no longer zeroed out incorrectly.
- **Parameter validation semantics**: `#[Between(ruleValue:'1,2')]` uses Laravel's numeric `between` semantics; use `#[DigitsBetween]` to limit digit count.
- **Group order**: a method-level `#[Group]` prefix is prepended before class-level prefixes (e.g. `method-scope/basic/...`), which may differ from the order used in route names.

### 6.1 Runtime compatibility matrix

The `Singleton` store and the Redis client are chosen from runtime capabilities automatically — no manual switch:

| Runtime | Singleton store | Redis client | Reuse strategy |
| --- | --- | --- | --- |
| PHP-FPM | `StaticStore` (in-process, discarded with the request process) | phpredis | New connection per request, identical to previous behaviour |
| Octane + RoadRunner | `StaticStore` (lives in the worker process) | phpredis | One reused connection per worker |
| Octane + FrankenPHP | `StaticStore` (lives in the worker thread) | phpredis (not shared across threads) | `ping()` health check before reuse, reconnect when dropped; connect/read/write timeouts set |
| Octane + Swoole (default `enable_coroutine=false`) | `StaticStore` | phpredis | One request at a time per worker, equivalent to the RoadRunner model |
| Octane + Swoole (coroutines enabled) | `CoroutineStore` (isolated per coroutine id) | Swoole < 6 uses `Swoole\Coroutine\Redis`; Swoole ≥ 6 uses a phpredis connection exclusively borrowed inside the coroutine | Exclusive checkout plus a return pool; connections return automatically when the coroutine ends |

Detection logic (`Utils\Runtime`):

- `Runtime::inSwooleCoroutine()`: the `swoole` or `openswoole` extension is loaded (OpenSwoole supported since v2.0.8beta) and `Swoole\Coroutine::getCid() > 0`. Only then are the coroutine store and coroutine Redis client enabled; every other runtime keeps phpredis, so FPM / RoadRunner behaviour is unchanged.
- `Runtime::isFrankenPHP()`: `PHP_SAPI === 'frankenphp'` or `octane.server === 'frankenphp'`.
- Swoole 6 removed `Swoole\Coroutine\Redis`; the pool falls back to a phpredis connection borrowed exclusively inside the coroutine. Because no connection is held by two coroutines at once, data cannot interleave even without socket hooking — blocking calls simply occupy the worker.
- Without the `swoole` / `openswoole` extension none of these branches run; `RedisClient::getRaw()` returns a native `\Redis`. In coroutine mode it returns `null`, so use `RedisClient::singleton()->getInstance()` instead — it returns a `RedisConnection` (`set/get/del/eval/ping/close`). Since v2.0.8beta `PhpRedisConnection::__call()` transparently forwards unimplemented methods to the underlying phpredis client, so code calling legacy `\Redis` methods such as `hSet` / `zAdd` / `expire` directly keeps working after upgrade (BC compatibility).

**Verified runtime combinations** (v2.0.8beta; the same 43-case HTTP suite + lock race + request-isolation stress, all PASS):

| Runtime | PHP / extension | Detection | Result |
| --- | --- | --- | --- |
| PHP-FPM | PHP 8.2 | non-coroutine, non-FrankenPHP | 43/43 PASS |
| Octane + RoadRunner | PHP 8.3 CLI | `inSwooleCoroutine=false` | 43/43 PASS |
| Octane + Swoole | PHP 8.3.38 ZTS + swoole 6.3.2 | in-coroutine `cid=1`, `inSwooleCoroutine=true` | 43/43 PASS |
| Octane + FrankenPHP | FrankenPHP 1.12.6 (embedded PHP 8.5.9 ZTS) | `PHP_SAPI=frankenphp`, `isFrankenPHP=true` | 43/43 PASS |

> Verification notes: Swoole was tested on a ZTS build and works. In the isolation stress test, Swoole reuses Redis objects per worker process and FrankenPHP shares them per worker thread — both match their respective models, with no injection cross-talk or Context residue. The highest-priority validation-exception lock-leak fix (H2) was also regression-tested on both the Swoole coroutine-Redis and FrankenPHP phpredis branches. If you declare OpenSwoole support, ensure the coroutine branch is detected via the `openswoole` extension name (supported since v2.0.8beta).

Redis options (`redis.master` in `config/annotation.php`):

| Option | Default | Notes |
| --- | --- | --- |
| `timeout` | `5` | Connect timeout (seconds); the coroutine client reuses it |
| `read_timeout` / `write_timeout` | Same as `timeout` | phpredis read/write timeouts, preventing a dead socket from hanging a worker |
| `persistent` | `false` | Enables `pconnect` to reuse connections across long-lived FrankenPHP threads |
| `pool_size` | `32` | Coroutine Redis pool size (Swoole coroutine mode only) |

> Coroutine mode caveat: `Singleton` buckets data by coroutine id and cleans up when the request (coroutine) ends. Do not pass stored object references between coroutines; `Singleton::clear()` only clears the current coroutine.

### 6.2 Command cheat sheet

| Command | Purpose | When to run |
|---|---|---|
| `php artisan annotation:version [--json]` | Show the installed package version (and PHP/Laravel requirements) | Confirm version after upgrade, troubleshooting |
| `php artisan annotation:config` | Publish `config/annotation.php` | First install |
| `php artisan annotation:route` | Scan controllers and generate route caches | After annotation changes, before release |
| `php artisan annotation:node` | Generate menu/permission nodes into the configured driver | After node changes |
| `php artisan annotation:node_store` | Create the node table | First use of node features |
| `php artisan annotation:clear [--dry-run]` | Remove `routes / proxies / inject / nodes` output | Cache troubleshooting, branch switching |
| `php artisan annotation:verify [--limit=20]` | Rebuild in a temp directory and diff against the cache; non-zero exit when stale | CI, release pipelines |

Suggested release order: `annotation:route` → `route:cache` → restart FPM/Octane workers. Put `annotation:verify` in the build stage and fail the pipeline when it exits non-zero.

---

## 7. Contributing

- Author: [Crastlin's blog](https://learnku.com/blog/Crastlin)
- Email: crastlin@163.com

## 8. Important Notice

> **Please comply with applicable laws and regulations when using this package. Do not use it in illegal applications. The author assumes no responsibility for any consequences or legal liability arising from such use.**

---

## 9. FAQ

**Q1: I changed annotations but the route still behaves the old way.**
Check in order: did you run `annotation:route`; is `route:cache` enabled (run `route:cache` again); did you restart Octane workers; finally run `annotation:verify` to confirm the cache is current.

**Q2: The log shows `Invalid route action: [App\Http\Controllers\xxx]`.**
Older versions used a bare method name as the action, so a method sharing its name with a global class (e.g. `redis`) was treated as invokable by Laravel. Since v2.0.8beta it emits an explicit `Class@method`; run `annotation:route` once after upgrading.

**Q3: Can I use it without the Redis extension?**
Yes. Routing, injection, validation and menu annotations do not need Redis; only `#[SyncLock]`, `#[SyncLockByToken]` and direct `RedisClient` usage require `ext-redis` (now a `suggest`). A clear exception is thrown instead of a missing-class error.

**Q4: Why doesn't `Singleton` keep data across requests under Octane?**
`Singleton` is worker-scoped storage, not global storage. RoadRunner/FPM reuse one copy per worker; Swoole with coroutines isolates data per coroutine id and releases it when the coroutine ends. Use `Context` for request-scoped state.

**Q5: Why doesn't `#[Between(ruleValue: '1,2')]` limit the length to 1–2 characters?**
It follows Laravel's numeric `between` semantics. Use `#[DigitsBetween]` for digit count, e.g. `#[DigitsBetween(ruleValue: '1,2')]`.

**Q6: The path generated by `#[Group]` is not in the order I expected.**
A method-level `#[Group]` prefix is prepended before class-level prefixes (e.g. `method-scope/basic/...`). Declare prefixes in one place when order must be fixed.

**Q7: Changes to a resource controller do not take effect.**
Since v2.0.8beta resource route caches also validate `mtime + md5_file`; on older versions run `annotation:route` manually, or clear the cache once after upgrading. Also note that a class-level `#[Group]` prefix is now concatenated into the resource URI (see 2.4).

**Q8: The cache directory reports permission errors.**
`annotation_path` (default `data`) must be writable by both the web user and the CLI user; in containers keep the UID aligned, otherwise CLI-generated files can be unreadable by FPM (or vice versa).

**Q9: Should `auto_create_case` be enabled in production?**
Not recommended. Disable auto creation in production and run `annotation:route` explicitly during release, paired with `annotation:verify`; auto creation is for development only.

**Q10: What should I watch out for when upgrading from v1?**
v2 requires PHP ≥ 8.2 and Laravel ≥ 12, uses the `Crastlin\LaravelAnnotation` namespace, and replaced docblock annotations with native attributes. See the next section for migration steps.

---

## 10. Versions and Upgrades

### 10.1 Version requirements

| Version | PHP | Laravel | Notes |
|---|---|---|---|
| v2.0.8beta (current) | ≥ 8.2 | ≥ 12.0 | Fixes lock leak, resource-route groups, multi-module fallback and injection type conversion on top of v2.0.7beta; adds `annotation:version`; OpenSwoole support; verified on four runtimes |
| v2.0.7beta | ≥ 8.2 | ≥ 12.0 | Dual route-cache validation, `Fallback`/`name`, Octane/FrankenPHP support, Context facade (commit `dc0c13e`, audit baseline) |
| v2.0.6 | ≥ 8.2 | `^v12.77.0` | Initial Octane/FrankenPHP support, Context facade |
| v1.x | 7.x | 5.8 | Docblock annotations, no longer maintained |

> Note: the audit baseline was Packagist `v2.0.7beta` (commit `dc0c13e`). The current optimised build applies the fixes below and is released as `v2.0.8beta`, verified under PHP-FPM, Octane + RoadRunner, Octane + Swoole (including ZTS) and Octane + FrankenPHP runtimes (see 6.1). Run `php artisan annotation:version` to see the installed version.

### 10.2 Changes in v2.0.8beta (from v2.0.7beta)

- Interceptor/lock: a validation exception leaked the distributed lock (H2); validation and callback now share one `try/finally`, so the lock is always released on the error path.
- Routing: `#[Fallback]` was not applied and conflicted across modules — now globally unique and written to `GlobalFallback/route.php`; the `name:` parameter was ignored; resource routes now inherit class-level `#[Group]` prefix/domain/middleware; same-second controller edits kept a stale cache and resource route caches never expired.
- Commands: `annotation:clear` now also clears Laravel's compiled route cache; `annotation:verify` added for CI cache-freshness checks; `annotation:version [--json]` added to query the installed version (sourced from the single `Version::VERSION` constant).
- Injection: with `auto_conversion_type` enabled, `gettype()` is normalized before comparison, so `int` / `float` / `bool` values are no longer zeroed out.
- Redis/runtime: OpenSwoole support; `getInstance()` forwards legacy `\Redis` methods (BC); cache keys include full credentials; connect/read/write timeouts and coroutine-pool health checks improved.
- Dependencies: `laravel/framework` relaxed to `^12.0`; `ext-redis` moved to `suggest` (needed only by locks, node cache and `RedisClient`).
- Compatibility: old caches (no `hash`, `resources` as a plain list) still load and are upgraded automatically on the first `annotation:route`.
- Known limitations (deferred, not defects): without fallback metadata, a 404 for an unknown path still triggers a full rescan (M12 — deferred because global uniqueness makes behaviour deterministic and changing map metadata risks stale caches); `SyncLock` is not effective on the direct `__invoke` call path (M14 — a design-level refactor beyond the scope of a safety patch).

**Upgrade steps:**

```shell
composer update crastlin/laravel-annotation_v2 -W
php artisan annotation:clear
php artisan annotation:route
php artisan annotation:verify
php artisan optimize:clear   # if route/config caching is enabled
```

### 10.3 Migrating from v1 to v2

1. Move to PHP 8.2+ and Laravel 12+, and rewrite annotations as native attributes.
2. Switch the namespace to `Crastlin\LaravelAnnotation` and replace attribute class names per sections 2, 4 and 5.
3. Republish the config with `php artisan annotation:config`, then adjust `annotation_path`, `route.namespace`, `node` and `redis` as needed.
4. Regenerate every cache: `annotation:route`, `annotation:node`, then run `annotation:verify` once.
5. Old docblock annotations are not migrated automatically; convert controllers one by one and verify the route list on a branch before merging.
