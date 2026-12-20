# laravel-annotation 使用指南

<p>
<a href="https://packagist.org/packages/crastlin/laravel-annotation_v2"><img src="https://img.shields.io/packagist/v/crastlin/laravel-annotation_v2" alt="Latest Version"></a>
<a href="https://packagist.org/packages/crastlin/laravel-annotation_v2"><img src="https://img.shields.io/packagist/dt/crastlin/laravel-annotation_v2" alt="Downloads"></a>
<img src="https://img.shields.io/badge/php-%3E%3D8.2-blue" alt="PHP >= 8.2">
<img src="https://img.shields.io/badge/laravel-12.0%2B-blue" alt="Laravel >= 12.0">
<a href="https://packagist.org/packages/crastlin/laravel-annotation_v2"><img src="https://img.shields.io/packagist/l/crastlin/laravel-annotation_v2" alt="License"></a>
</p>

> English version: [README.en.md](README.en.md)

> 从 PHP 8 开始，PHP 已原生支持 [注解（Attribute）](https://www.php.net/releases/8.0/zh)，这让我们可以构建更高效、更好用的注解工具。`laravel-annotation_v2` 基于原生 Attribute 提供路由、菜单权限、拦截器（并发锁 / 验证器集成）与依赖注入等能力；同时支持 Laravel Octane 常驻 worker 运行模式，并新增上下文 Facade，可在请求生命周期内自定义存储数据与对象、支持 Service 依赖注入绑定的上下文热更新（适用于 invoke 代理调用）。

- **支持位置**：类（Class）、属性（Property）、构造方法（Constructor）、Setter 方法（Method）、参数（Parameter）。
- **注入能力**：支持 Laravel `config` 配置注入与 `Env` 环境变量注入。
- **运行模式**：兼容 PHP-FPM 与 Laravel Octane（RoadRunner / Swoole / FrankenPHP）。

### 版本与分支

| 分支 | 适用环境 | 仓库 |
|---|---|---|
| **v2（当前文档）** | Laravel 12.0+，PHP ≥ 8.2，PHP-FPM / Octane | [CrastLin/laravel-annotation_v2](https://github.com/CrastLin/laravel-annotation_v2) |
| v1 | Laravel 5.8 + PHP 7.x | [CrastLin/laravel-annotation](https://github.com/CrastLin/laravel-annotation) |
| v1 Demo | Laravel 5.8 + PHP 7.x 使用示例 | [CrastLin/laravel-annotation-demo](https://github.com/CrastLin/laravel-annotation-demo) |

## 目录

- [1. 环境与安装](#1-环境与安装)
  - [1.1 环境要求](#11-环境要求)
  - [1.2 安装依赖包](#12-安装依赖包)
  - [1.3 注册服务提供者](#13-注册服务提供者)
  - [1.4 生成配置与缓存目录](#14-生成配置与缓存目录)
- [2. 路由模块](#2-路由模块)
  - [2.1 路由定义](#21-路由定义)
  - [2.2 Route 参数说明](#22-route-参数说明)
  - [2.3 路由分组](#23-路由分组)
  - [2.4 资源路由](#24-资源路由)
  - [2.5 路由生成](#25-路由生成)
  - [2.6 路由命名与兜底路由](#26-路由命名与兜底路由)
  - [2.7 路由注解速查](#27-路由注解速查)
- [3. 菜单权限](#3-菜单权限)
  - [3.1 配置第一个节点](#31-配置第一个节点)
  - [3.2 配置父节点](#32-配置父节点)
  - [3.3 参数说明](#33-参数说明)
  - [3.4 多态控制器应用](#34-多态控制器应用)
- [4. 拦截器](#4-拦截器)
  - [4.1 请求并发锁](#41-请求并发锁)
  - [4.2 SyncLock 参数说明](#42-synclock-参数说明)
  - [4.3 验证器](#43-验证器)
  - [4.4 参数验证](#44-参数验证)
  - [4.5 验证注解速查](#45-验证注解速查)
- [5. 依赖注入](#5-依赖注入)
  - [5.1 三种实现方式](#51-三种实现方式)
  - [5.2 控制器类注入](#52-控制器类注入)
  - [5.3 自定义注入](#53-自定义注入)
  - [5.4 参数注入](#54-参数注入)
  - [5.5 自定义类注入](#55-自定义类注入)
  - [5.6 接口注入](#56-接口注入)
- [6. 运行与兼容性](#6-运行与兼容性)
  - [6.1 运行模式适配矩阵](#61-运行模式适配矩阵)
  - [6.2 命令速查](#62-命令速查)
- [7. 代码贡献](#7-代码贡献)
- [8. 使用必读](#8-使用必读)
- [9. 常见问题](#9-常见问题)
- [10. 版本与升级](#10-版本与升级)

---

## 1. 环境与安装

### 1.1 环境要求

| 依赖 | 版本要求 |
|---|---|
| PHP | ≥ 8.2（推荐 ≥ 8.3） |
| Laravel | ≥ 12.0（[Laravel 12.x 中文文档](https://learnku.com/docs/laravel/12.x)） |
| ext-redis | 可选；仅 `#[SyncLock]`、`#[SyncLockByToken]` 与内置 Redis 客户端需要 |

### 1.2 安装依赖包

```shell
composer require crastlin/laravel-annotation_v2:v2.0.8beta
```

> Tips：也可以直接在 `composer.json` 的 `require` 中声明：`"crastlin/laravel-annotation_v2": "v2.0.8beta"`。

安装后可执行 `php artisan annotation:version` 确认当前安装的版本号（`--json` 输出结构化信息）。

### 1.3 注册服务提供者

在 `bootstrap/providers.php` 中注册 `AnnotationProvider`：

```php
<?php

use App\Providers\AppServiceProvider;
use Crastlin\LaravelAnnotation\AnnotationProvider;

return [
    AppServiceProvider::class,
    AnnotationProvider::class,
];
```

### 1.4 生成配置与缓存目录

生成注解配置文件 `config/annotation.php`：

```shell
sudo -u www php artisan annotation:config
```

> 注意：
> - 根据功能需要，程序会在运行时生成缓存文件以加速。缓存根目录由 `config/annotation.php` 的 `annotation_path` 项决定，默认为项目根目录下的 `data` 目录，**需提前创建并授予读写权限**。
> - 各配置项会在下文对应功能中详细说明。

---

## 2. 路由模块

### 2.1 路由定义

在控制器方法上使用路由注解即可快速创建路由（类上必须标注 `#[Controller]`，否则会被排除扫描）：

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

以上注解会在 `/data/routes` 目录下生成对应路由文件：

```php
Route::controller(App\Http\Controllers\Portal\IndexController::class)->group(function () {
    Route::any('index', 'App\\Http\\Controllers\\Portal\\IndexController@home')->name('index');
});
```

`Route` 注解默认请求类型为 `any`，可通过 `method` 参数指定请求类型：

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

或直接使用 `PostMapping`：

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

以上限制了只接受 POST 请求，生成的路由文件为：

```php
Route::controller(App\Http\Controllers\Portal\IndexController::class)->group(function () {
    Route::post('index', 'App\\Http\\Controllers\\Portal\\IndexController@home')->name('index');
});
```

### 2.2 Route 参数说明

| 参数 | 类型 | 说明 |
|---|---|---|
| `path` | string | 路由路径，可自定义。未配置时按 `Controllers` 目录层级生成，例如未定义 `path` 时地址为 `/Portal/Index/home` |
| `method` | `Enum\Method` | 限制请求类型（POST / GET / REQUEST 等），默认为 `any`。支持的类型见包目录 `Enum\Method` |
| `methods` | `Method[]` | 数组类型，定义多个请求类型限制（即多个 `Method` 枚举对象） |
| `name` | string | 路由名称 |
| `where` | array | 路由条件，用于约束路由参数。例如 `path` 为 `/index/{id}` 时可配置 `['id' => '[0-9]+']`，更多条件路由见 `Annotation/Attributes/Route` 目录（包含 `Where` 等注解） |

> 更多路由注解请查看 `Router` 接口的实现类，包括常用的 `PostMapping` / `GetMapping` / `AnyMapping` 等。

### 2.3 路由分组

使用 `Group` 注解实现路由分组：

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

以上注解生成的路由：

```php
Route::prefix('api')
    ->controller(App\Http\Controllers\Portal\IndexController::class)->group(function () {
        Route::post('index', 'App\\Http\\Controllers\\Portal\\IndexController@home')->name('api.home');
        Route::post('article', 'App\\Http\\Controllers\\Portal\\IndexController@news')->name('api.news');
    });
```

对应路由地址：`/api/index` 与 `/api/article`。

**使用路由中间件：**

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

// 在 App\Http\Kernel.php 的 $routeMiddleware 中配置中间件映射
protected $routeMiddleware = [
    'checker' => \App\Http\Middleware\Checker::class,
];
```

生成的路由配置：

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

> 中间件也可通过 `Middleware` 注解绑定，名称可直接指定中间件类地址，多个中间件可定义为数组：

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

    #[PostMapping("article")]
    function news()
    {
        // todo
    }
}
```

**绑定域名**可配置 `Group` 的 `domain` 参数，或使用 `Domain` 注解：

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

> Tips：`Group` 支持类注解和方法注解，可配合 `Domain` / `Middleware` 注解使用。可在 `config/annotation.php` 的 `route` 配置项中配置 `root_group` 实现模块化分组。

**根路由分组**（默认不分组）格式如下：

```php
return [
    'route' => [
        // ...
        'root_group' => [
            // 用户模块
            'User'  => ['prefix' => 'user',  'domain' => 'user.xxx.com',  'middleware' => 'user.check'],
            // 管理后台
            'Admin' => ['prefix' => 'admin', 'domain' => 'admin.xxx.com', 'middleware' => 'admin.check'],
        ],
        // ... 更多模块
    ],
];
```

### 2.4 资源路由

> 资源路由（Restful API）以固定的请求方式与路由参数组合为标准，可快速注册一组路由。使用 `ResourceMapping` / `ApiResourceMapping` 注解生成一组资源路由，并实现 `Crastlin\LaravelAnnotation\Extra\ResourceInterface` 接口快速生成对应方法。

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

> 资源路由同样继承类级 `#[Group]` / `#[Prefix]` / `#[Domain]` / `#[Middleware]` 的 `prefix`、`domain`、`middleware` 配置（v2.0.8beta 修复）。与Laravel原生 `RouteRegistrar::resource()` 不同，这里的类级 `prefix` 会**直接拼进资源 URI**（例如 `#[Group("api")]` + `#[ResourceMapping("product")]` 生成 `Route::resource('api/product', ...)`），`domain` / `middleware` 以链式方式附加。

### 2.5 路由生成

路由自动生成开关可在 `config/annotation.php` 中修改（`route` → `auto_create_case`），默认在开发环境自动生成。也可执行以下命令主动生成路由：

```shell
sudo -u www php artisan annotation:route
```

> Tips：建议在生产环境配置 hook，在每次发版完成后自动更新路由。

### 2.6 路由命名与兜底路由

`#[XxxMapping]` 的 `name` 参数用于显式指定路由名；不传时按解析后的路径自动生成（保持模块/前缀一致）：

```php
#[Controller]
class UserController
{
    #[GetMapping('profile', name: 'user.profile')]
    function profile()
    {
        // route('user.profile')
    }

    // 兜底路由：生成 Route::fallback(...)，放在所有控制器分组之外
    #[Fallback(name: 'fallback')]
    function notFound()
    {
        return response()->json(['code' => 404, 'msg' => 'Not Found'], 404);
    }
}
```

> Tips（v2.0.8beta 修复）：`Fallback` 现在是**全局唯一**的——所有模块只注册第一条 `Route::fallback()`，统一写入 `data/routes/GlobalFallback/route.php`；存在多个兜底路由时，重复 `name` 会通过 `error_log` 告警。同一方法上若写了其它路由注解会被忽略；单路由（single）与资源（resource）控制器不参与 fallback 收集。

### 2.7 路由注解速查

> 路由注解需配合类上的 `#[Controller]`；资源路由另加 `#[ResourceMapping]` / `#[ApiResourceMapping]`。方法未标注路由注解时不会生成路由。

**按 HTTP 方法（方法级）**

| 注解 | 生成的调用 | 说明 |
|---|---|---|
| `#[GetMapping]` | `Route::get()` | 查询 |
| `#[PostMapping]` | `Route::post()` | 提交 |
| `#[PutMapping]` | `Route::put()` | 全量更新 |
| `#[PatchMapping]` | `Route::patch()` | 局部更新 |
| `#[DeleteMapping]` | `Route::delete()` | 删除 |
| `#[OptionsMapping]` | `Route::options()` | 预检 |
| `#[AnyMapping]` | `Route::any()` | 任意方法 |
| `#[RequestMapping]` | `Route::match(['GET','POST'], ...)` | 固定 GET + POST，构造参数仅 `path`、`name` |
| `#[MatchMapping]` | `Route::match([...])` | 第一个参数传 `Method` 数组，其后 `path`、`name` |
| `#[Route]` | 由 `method` / `methods` 决定 | 通用写法；`method` 默认 `Method::ANY`，`methods` 非空时改用 `match` |

**类级分组与路由属性**

| 注解 | 目标 | 说明 |
|---|---|---|
| `#[Controller]` | 类 | 标记为注解控制器，参与扫描 |
| `#[Group(prefix, middleware, domain)]` | 类 | 前缀 + 中间件 + 域名的分组 |
| `#[Prefix('admin')]` | 类 | 仅追加路径前缀 |
| `#[Domain('api.example.com')]` | 类 | 绑定域名 |
| `#[Middleware('auth')]` | 类 | 追加路由中间件，支持数组 |
| `#[ResourceMapping]` / `#[ApiResourceMapping]` | 类 | 资源路由（`resource` / `apiResource`） |

**参数约束（独立路由注解，`path` 必填）**

| 注解 | 生成的调用 |
|---|---|
| `#[RouteWhere('user/{id}', ['id' => '\d+'])]` | `Route::post('user/{id}')->where(['id' => '\d+'])` |
| `#[RouteWhereIn('user/{id}', 'id', '1,2,3')]` | `Route::post('user/{id}')->whereIn(['id'], ['1','2','3'])` |
| `#[RouteWhereAlpha('user/{nick}', keys: 'nick')]` | `Route::post('user/{nick}')->whereAlpha(['nick'])` |
| `#[RouteWhereAlphaNum]` / `#[RouteWhereNumeric]` / `#[RouteWhereUuid]` | 同理生成 `Route::post(...)`，再追加 `whereAlphaNum` / `whereNumeric` / `whereUuid`；`keys` 默认 `*` 表示全部参数 |

> 这些注解本身即路由定义（默认 `Method::POST`），可直接配合 `method:`、`name:` 使用；通用 `#[Route]` 也可用 `where:` 直接约束。不要与 `#[GetMapping]` 等写在同一个方法上。

**兜底与命名**

| 注解/参数 | 说明 |
|---|---|
| `#[Fallback]` / `#[Fallback(name: 'fallback')]` | 全局唯一兜底路由，生成 `Route::fallback()`，写入 `GlobalFallback/route.php` |
| `name:` 参数 | 显式路由名；未传时按最终路径生成 |

> 约定与限制：
> - `path` 省略时按 `控制器目录/方法名` 生成；`name` 省略时按最终路径生成（含模块与前缀）。
> - `#[Fallback]` 全局只取第一条，统一写入 `GlobalFallback/route.php`；重复 `name` 会告警；同一方法上的其它路由注解会被忽略；single/resource 控制器不参与收集。
> - 方法级 `#[Group]` 的前缀排在类级前缀之前，命名与路径拼接时需留意（见第 6 节）。


---

## 3. 菜单权限

> 开发后台时常需要功能菜单与角色权限分配。使用注解的好处是：开发时即可定义好菜单树与权限节点，无需在数据库中繁琐添加，只需执行生成命令即可将注解中的菜单树与权限节点写入数据库，便于环境切换与移植。

### 3.1 配置第一个节点

使用 `Tree` 配置根节点，使用 `Node` 配置子节点：

```php
#[Tree("首页")]
#[Controller]
class IndexController
{
    #[Node("数据")]
    #[PostMapping("data_list")]
    function dataList()
    {
        // todo
    }

    #[Node("新闻")]
    #[PostMapping("articles")]
    function newsList()
    {
        // todo
    }
}
```

生成节点：

```shell
sudo -u www php artisan annotation:node
```

首次生成节点时，需先执行以下命令在数据库创建 `node` 表：

```shell
sudo -u www php artisan annotation:node_store
```

生成的节点结构如下：

```text
- 首页
    - 数据
    - 新闻
    - ...
```

> Tips：每个控制器可配置成一个根节点，控制器内的所有方法默认为该根节点的子节点。

### 3.2 配置父节点

可通过 `parent` 参数自定义父节点：

```php
#[Tree("首页")]
#[Controller]
class IndexController extends \Illuminate\Routing\Controller
{
    #[Node("数据")]
    #[PostMapping("data")]
    function dataList()
    {
        // todo
    }

    #[Node(name: "数据详情", parent: "dataList")]
    #[PostMapping]
    function detail()
    {
        // todo
    }

    #[Node("新闻")]
    #[PostMapping("articles")]
    function newsList()
    {
        // todo
    }

    #[Node("新闻详情", parent: "newsList")]
    #[PostMapping("article")]
    function news()
    {
        // todo
    }
}
```

生成的节点结构如下：

```text
- 首页
    - 数据
        - 数据详情
    - 新闻
        - 新闻详情
    - ...
```

### 3.3 参数说明

**`Tree` / `Node` 通用参数：**

| 参数 | 说明 |
|---|---|
| `name` | 节点名称，用于权限节点名称显示与前端菜单名称显示 |
| `sort` | 菜单排序。存在多个根（相对）节点时用于排序，默认按生成顺序排序 |
| `isMenuNode` | 是否设置为菜单，用于前端菜单显示配置。`Tree` 注解默认为菜单节点，`Node` 注解默认隐藏菜单 |
| `isAuthNode` | 是否需要验证权限，用于角色权限验证配置。`Tree` 注解默认不验证，`Node` 注解默认需要鉴权 |
| `preNamedSubMethods` | 定义需要前置名称的方法名，多个用逗号分隔。若控制器为多态实现且方法定义在父类中，需要为父类方法增加前置名称（子类的 `Tree` 注解定义）时，在子类 `Tree` 注解定义该参数 |
| `virtualNode` | 定义根节点虚拟节点方法名称，默认 `defaultPage` |
| `checkMode` | 检测模式。配置为强验证模式（`NodeMode::STRICT_MODE`）时，生成节点会检查当前控制器是否存在未配置 `Node` 注解的方法，否则抛出 `AnnotationException` 异常 |

**`Node` 专属参数：**

| 参数 | 说明 |
|---|---|
| `parent` | 定义父节点名称，默认为当前控制器的 `virtualNode` 节点。若父节点不在当前控制器，则配置 `{controller}/{action}`，例如 `parent: "User/index"`；跨模块时配置 `{prefix}/{controller}/{action}`，例如 `parent: "portal/User/index"` |
| `code` | 定义节点分类，用于日志、按钮级权限配置。`code` 为 `Enum` 类型，可选类型见 `Crastlin\LaravelAnnotation\Enum\NodeCode` |
| `icon` | 定义前端主菜单图标，一般为前端样式名称或图标 URL 地址 |
| `remark` | 节点备注，用于角色授权时的节点显示 |
| `ignore` | 忽略该节点。配置为 `true` 时跳过该节点生成 |
| `delete` | 删除该节点，用于废弃的方法删除权限节点 |
| `component` | 组件名称，用于前端 Vue 项目中组件页面的引用 |

> Tips：执行生成节点后，修改方法名会产生无法删除的无用节点数据。建议方法确定后再执行生成命令，否则只能清空 `node` 表数据后重新生成。

### 3.4 多态控制器应用

```php
#[Tree("动物园")]
abstract class Animal extends \Illuminate\Routing\Controller
{
    #[Node("主页", isMenuNode: true)]
    #[PostMapping]
    function index()
    {
        // todo
    }

    #[Node("观看时间", isMenuNode: true)]
    #[PostMapping]
    function schedule()
    {
        // todo
    }
}

#[Tree("长颈鹿", preNamedSubMethods: "index,schedule")]
#[Controller]
class GiraffeController extends Animal
{
}

#[Tree("老虎", preNamedSubMethods: "index,schedule")]
#[Controller]
class TigerController extends Animal
{
}
```

以上两个控制器生成的节点名称分别为：长颈鹿主页、长颈鹿观看时间、老虎主页、老虎观看时间。

---

## 4. 拦截器

### 4.1 请求并发锁

> 当同一请求（公共级 / 用户级 / 项目级等）需要限制并发时，可使用 `SyncLock` 注解控制器方法。`SyncLock` 采用 Redis `set` 实现，Redis 配置默认读取 Laravel `env` 配置项，也可在生成的 `config/annotation.php` 中自定义。

#### 使用 `SyncLock` 注解

```php
#[Tree("首页")]
#[Controller]
class IndexController extends \Illuminate\Routing\Controller
{
    #[Node("数据")]
    #[PostMapping("data_list")]
    function dataList()
    {
        // todo
    }

    #[Node("新闻")]
    #[PostMapping("articles")]
    function newsList()
    {
        // todo
    }

    #[SyncLock(suffix: "{post.id}")]
    #[Node("更新", parent: "newsList")]
    #[PostMapping]
    function updateNews()
    {
        // todo
    }
}
```

以上 `updateNews` 方法在并发相同 `id` 请求时，会响应「正在更新中」的提示。

### 4.2 SyncLock 参数说明

| 参数 | 说明 |
|---|---|
| `expire` | 加锁有效期，超过有效期后自动解除该锁。当请求内存在未处理异常或配置了 `once: true` 时，会在一个加锁周期后解除 |
| `name` | 锁名称，不配置时默认为 `{模块名}_{控制器名}_{方法名}` |
| `once` | 限制在锁有效期内只能请求一次，请求完成后不会自动释放锁 |
| `code` | 锁被阻断访问时返回的响应 code。`Extra/ResponseCode` 枚举已定义常用代码，也可自定义枚举类实现 `Extra/ResponseCodeEnum` 接口 |
| `msg` | 锁被阻断访问时返回的响应错误信息 |
| `response` | 自定义响应数据格式（数组类型），以 JSON 格式响应 |
| `prefix` | 自定义锁前置 key |
| `suffix` | 自定义锁名后缀，可通过花括号取请求变量。例如以 POST 请求的 `id` 为后缀使用 `{post.id}`。支持的请求类型：`input` / `get` / `post` / `header` / `query` / `date` |
| `suffixes` | 组合后缀定义，可配置多个后缀名或请求变量 |

> 如需按登录身份进行并发限制，可使用 `SyncLockByToken`，其 `suffix` 参数可通过参数或配置文件 `config/annotation.php` 的 `interceptor` → `lock` → `token` 配置，默认配置为 `{header.token}`。

### 4.3 验证器

#### 4.3.1 使用 `Validation` 注解快速开启验证器

```php
#[Controller]
class IndexController extends \Illuminate\Routing\Controller
{
    #[Validation(field: "message", rule: "required", attribute: "留言", message: ":attribute不能为空")]
    #[PostMapping("submitMsg")]
    function saveMessage()
    {
        // todo
    }
}
```

以上注解等同于：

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
            'message.required' => ':attribute不能为空',
        ], [
            'message' => '留言',
        ]);
        if ($validator->fails())
            return ['code' => 500, 'msg' => $validator->errors()->first()];

        // todo
    }
}
```

#### 4.3.2 创建多条件验证

```php
#[Controller]
class IndexController extends \Illuminate\Routing\Controller
{
    #[Validation(rules: [
        "username" => ["required", "alpha_dash"],
        "message"  => ["required"],
    ], messages: [
        'username.required'   => ":attribute不能为空",
        'username.alpha_dash' => ":attribute只能是大小写字母、数字或下划线",
        'message.required'    => ":attribute不能为空",
    ], attributes: [
        "username" => "用户名",
        "message"  => "留言",
    ])]
    #[PostMapping("submitMsg")]
    function saveMessage()
    {
        // todo
    }
}
```

#### 4.3.3 创建验证器类

> 验证类需继承基类 `Crastlin\LaravelAnnotation\Extra\Validate`。该基类已实现大量常用方法，并增加了 `callback` 验证器，可通过自定义方法实现验证。

在 `app` 目录下创建验证器目录 `Validate`，并创建 `MessageCheck` 类：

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
        "username" => "用户名",
        "message"  => "留言",
    ];

    protected function checkSafeTags(): bool
    {
        if (str_contains($this->data['message'], '<script'))
            return false;
        return true;
    }
}
```

> `Validate` 验证基类集成了大部分错误提示消息模板，可省去每次定义。

在控制器中定义 `Validation` 注解，并将 `class` 参数设为 `\App\Validate\MessageCheck::class`：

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

以上注解等同于：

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

`Crastlin\LaravelAnnotation\Extra\Validate` 也可使用匿名类扩展实现验证：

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
                "username" => "用户名",
                "message"  => "留言",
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

#### 4.3.4 使用独立验证器注解

> 注解类位于 `Crastlin\LaravelAnnotation\Annotation\Attributes\Validation` 目录下。

```php
namespace App\Http\Controllers\Portal;

use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation\Required;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation\Regex;

#[Controller]
class IndexController extends \Illuminate\Routing\Controller
{
    #[Required("username", attribute: "用户名")]
    #[Regex("username", ruleValue: "~^\w+$~", attribute: "用户名")]
    #[Required("message", attribute: "留言")]
    #[PostMapping("submitMsg")]
    function saveMessage()
    {
        // todo
    }
}
```

以上注解等同于：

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
            'required'       => ':attribute不能为空',
            'username.regex' => ':attribute格式不正确',
        ], [
            'username' => '用户名',
            'message'  => '留言',
        ]);
        if ($validator->fails())
            return ['code' => 500, 'msg' => $validator->errors()->first()];

        // todo
    }
}
```

### 4.4 参数验证

> 与方法验证器注解不同，参数验证注解依赖 `Crastlin\LaravelAnnotation\Extra\BaseController` 中的 `InvokeTrait`，后续的依赖注入、自定义类验证、依赖注入实现也基于它。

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

以上注解实现了请求 `id` 必须为 1 到 2 位的验证。

> Tips：参数验证器与方法验证器一样，可定义多个同时生效（例如 `#[Required]` 与 `#[Numeric]` 叠加）。

### 4.5 验证注解速查

> 全部位于 `Crastlin\LaravelAnnotation\Annotation\Attributes\Validation`，可用于方法或参数，且支持重复叠加。通用构造参数：`field`、`attribute`、`message`、`ruleValue`。

| 分类 | 注解 |
|---|---|
| 必填与存在 | `Required`、`RequiredIf`、`RequiredUnless`、`RequiredWith`、`RequiredWithAll`、`RequiredWithout`、`RequiredWithoutAll`、`RequiredArrayKeys`、`Filled`、`Present`、`Nullable` |
| 类型 | `Integer`、`Numeric`、`Boolean`、`IsArray`、`IsDate`、`Json`、`File`、`Image`、`Enum` |
| 数值与长度 | `Between`、`Digits`、`DigitsBetween`、`Gt`、`Gte`、`Lt`、`Lte`、`Max`、`Min`、`MultipleOf`、`Size` |
| 日期时间 | `After`、`AfterOrEqual`、`Before`、`BeforeOrEqual`、`DateEquals`、`DateFormat` |
| 格式与网络 | `Alpha`、`AlphaDash`、`AlphaNum`、`Email`、`Regex`、`NotRegex`、`StartsWith`、`ActiveUrl`、`Url`、`Uuid`、`Ip`、`Ipv4`、`Ipv6`、`MacAddress`、`Timezone` |
| 集合与去重 | `In`、`NotIn`、`InArray`、`Distinct` |
| 数据库 | `Exists`、`Unique`、`CurrentPassword` |
| 文件 | `Mimes`、`Mimetypes`、`Dimensions` |
| 条件与互斥 | `Same`、`Different`、`Confirmed`、`Accepted`、`AcceptedIf`、`Declined`、`DeclinedIf`、`Prohibited`、`ProhibitedIf`、`ProhibitedUnless`、`Prohibits`、`Exclude`、`ExcludeIf`、`ExcludeUnless`、`ExcludeWithout` |
| 中文本地化 | `SimpleChinese`、`SimpleChineseAlpha`、`SimpleChineseAlphaDash`、`SimpleChineseAlphaNum`、`IdCard`、`Mobile`、`MobileInternational` |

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

> `#[Between]` 使用 Laravel `between` 的数值大小语义；限制位数请用 `#[DigitsBetween]`。方法级 `#[Validation]` 用于挂载自定义验证器类，详见 4.3。


---

## 5. 依赖注入

### 5.1 三种实现方式

1. **控制器注入**：控制器类继承 `Crastlin\LaravelAnnotation\Extra\BaseController`。
2. **自定义类注入**：自定义类使用 `InvokeTrait`，并通过类调用方式实现中间方法转发调用（即魔术方法 `__invoke` 的使用）。
3. **接口注入**：定义 `Service` 接口层与 `Impl` 实现层，通过匿名代理类实现懒加载，性能更强（**推荐**）。

> **Tips：`InvokeTrait` 已内置常用成员：请求数据 `data`、响应码 `resCode`、错误信息 `errText`、返回数据 `result` 及对应 get 方法，可使用统一方法返回值（bool）与响应标准，有利于开发效率与标准化、减少 BUG，强烈推荐使用。**

### 5.2 控制器类注入

以下示例实现 `环境配置注入`、`配置注入`、`请求参数注入`：

```php
namespace App\Http\Controllers\Portal;

use Crastlin\LaravelAnnotation\Annotation\Attributes\Env;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Value;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Input\All;
use Crastlin\LaravelAnnotation\Extra\BaseController;

#[Controller]
class IndexController extends BaseController
{
    // 环境配置注入
    #[Env("APP_ENV")]
    protected string $env;

    // config 注入
    #[Value("app.debug")]
    protected bool $debug;

    // 请求参数注入，还可使用 Input / Get / Post / Query 等
    #[All]
    protected array $params;

    #[PostMapping("submitMsg/{id}")]
    function saveMessage()
    {
        // todo
    }
}
```

### 5.3 自定义注入

首先将数据绑定到容器（以下示例在中间件中绑定）：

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

然后在控制器中使用 `Autowired` 或带参数的 `Inject` 注解注入：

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

### 5.4 参数注入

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

### 5.5 自定义类注入

**1）在中间件中获取用户数据对象并绑定：**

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
            return response()->json(['code' => 400, 'msg' => '用户不存在']);

        Injection::bind('model.user', $user);

        return $next($request);
    }
}
```

**2）创建自定义类 `app/Service/UserService.php`，并使用 `InvokeTrait`：**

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

**3）在控制器中调用：**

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

> 以上示例中，`updateAvatar` 方法参数 `$avatar` 的注入规则为：自定义绑定数据 > 请求参数（form 或 json）中的 `avatar` 字段。

### 5.6 接口注入

> 使用接口注入前需先定义 `Service` 层与 `Impl` 实现层。

**1）定义 Service 接口 `app/Service/UserService.php`：**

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

**2）创建实现 `UserService` 的类 `app/Service/Impl/User.php`，并标注 `Service` 注解：**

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

**3）在控制器层调用：**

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

如需指定实现类，可使用 `Qualifier` 注解：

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

> Tips：使用接口类型注入只能使用 `Autowired` 注解，且实现类必须标注 `Service` 注解，否则会被排除。使用 `Qualifier` 指定实现类时可传类名或类命名空间地址。若非工厂模式，Service 层可不定义任何方法，只需在接口头部增加 `@mixin \App\Service\Impl\User`，IDE 即可自动映射方法提示。

---

## 6. 运行与兼容性

- **PHP-FPM**：按常规方式部署即可，注解生成的缓存文件位于 `annotation_path`（默认 `data`）目录。
- **Laravel Octane**：支持 RoadRunner / Swoole / FrankenPHP，通过 `php artisan octane:start --server=<驱动>` 启动（`--server` 可选 `roadrunner` / `swoole` / `frankenphp`，默认取 `config/octane.php` 的 `server`）。`data` 目录需可写，注解缓存与路由缓存会在 worker 启动时加载。三种驱动的启动示例：
  ```shell
  php artisan octane:start --server=swoole --host=0.0.0.0 --port=8000 --workers=4 --task-workers=2
  php artisan octane:start --server=frankenphp --host=0.0.0.0 --port=8000 --workers=4
  php artisan octane:start --server=roadrunner --host=0.0.0.0 --port=8000
  ```
  > Swoole 需安装 `ext-swoole`（或 `openswoole`，v2.0.8beta 起兼容）；FrankenPHP 需 `frankenphp` 可执行文件或通过 Octane 的 `frankenphp` 驱动启动。二者均为长驻 worker，修改注解后须重启 worker 才会重新加载缓存。
- **配置缓存**：执行 `php artisan config:cache` 后，`#[Env]` 注解在无法从 `env()` 取到值时会自动回退读取对应 `config`（如 `APP_ENV` → `config('app.env')`），因此建议同时保证配置项已在 `config/*.php` 中声明。
- **强制重建**：修改注解后若未自动生效，可执行 `php artisan annotation:route` 重新生成，必要时清理 `data/routes` 目录。
- **缓存维护**：`php artisan annotation:clear` 清理 `routes / proxies / inject / nodes` 生成目录（`--dry-run` 仅列出），并在 v2.0.8beta 起同时调用 `route:clear` 清理 Laravel 编译路由缓存，避免「clear + route」后仍 serve 旧路由；`php artisan annotation:verify` 在临时目录重建并与现有缓存比对，过期时返回非 0，适合放进 CI 或发布流水线。
- **缓存失效判定**：路由缓存以 `mtime + md5_file` 双条件校验，资源路由同样校验对应控制器，避免同一秒内修改导致缓存未更新。
- **参数验证语义**：`#[Between(ruleValue:'1,2')]` 使用 Laravel `between` 的数值大小语义；若需限制位数请使用 `#[DigitsBetween]`。
- **注入类型转换**：`config/annotation.php` 的 `inject.auto_conversion_type` 开启时，注入值会在类型不匹配时自动转换；v2.0.8beta 起 `gettype()` 结果先归一化（`integer`→`int`、`double`→`float`、`boolean`→`bool`、`NULL`→`null`）再与属性类型比较，避免 `int` / `float` / `bool` 值被错误清零。
- **Group 顺序**：方法级 `#[Group]` 前缀排在类级前缀之前（如 `method-scope/basic/...`），与路由名中的顺序可能不同。

### 6.1 运行模式适配矩阵

`Singleton` 存储层与 Redis 客户端均按运行时能力自动选择，无需手工切换：

| 运行模式 | Singleton 存储层 | Redis 客户端 | 复用策略 |
| --- | --- | --- | --- |
| PHP-FPM | `StaticStore`（进程内，随请求进程结束） | phpredis | 每请求新建连接，行为与旧版一致 |
| Octane + RoadRunner | `StaticStore`（worker 进程常驻） | phpredis | 每 worker 复用 1 个连接 |
| Octane + FrankenPHP | `StaticStore`（worker 线程常驻） | phpredis（线程间不共享实例） | 复用连接前执行 `ping()` 健康检查，断开则重建；连接/读/写均设超时 |
| Octane + Swoole（默认 `enable_coroutine=false`） | `StaticStore` | phpredis | 每 worker 串行处理，等价于 RoadRunner 模型 |
| Octane + Swoole（手动开启协程） | `CoroutineStore`（按 coroutine id 隔离） | Swoole < 6 用 `Swoole\Coroutine\Redis`；Swoole ≥ 6 用协程内独占的 phpredis | 独占借出 + 归还池，协程结束时自动归还 |

判定逻辑（`Utils\Runtime`）：

- `Runtime::inSwooleCoroutine()`：检测到 `swoole` 或 `openswoole` 扩展（v2.0.8beta 起兼容 OpenSwoole）且 `Swoole\Coroutine::getCid() > 0`。只有该条件成立才启用协程存储与协程 Redis 客户端，其余场景保持 phpredis，确保 FPM / RoadRunner 零回归。
- `Runtime::isFrankenPHP()`：`PHP_SAPI === 'frankenphp'` 或 `octane.server === 'frankenphp'`。
- Swoole 6 起官方移除了 `Swoole\Coroutine\Redis`，连接池会自动回退为「协程内独占借用的 phpredis 连接」；因连接不会被两个协程同时持有，即使未开启 socket hook 也不会串数据，只是阻塞调用会占用 worker。
- 未安装 `swoole` / `openswoole` 扩展时相关分支不会被触发；`RedisClient::getRaw()` 返回原生 `\Redis`。协程模式下该值为 `null`，请改用 `RedisClient::singleton()->getInstance()`，它返回 `RedisConnection`（`set/get/del/eval/ping/close`）。v2.0.8beta 起 `PhpRedisConnection::__call()` 会把未显式实现的方法透明转发到底层 phpredis，故旧版直接调用 `hSet` / `zAdd` / `expire` 等原生 `\Redis` 方法的代码在升级后仍可运行（BC 兼容）。

**已验证的运行组合**（v2.0.8beta，同一套 43 用例 HTTP 套件 + 锁竞争 + 请求隔离压力，全部 PASS）：

| 运行时 | PHP / 扩展 | 判定结果 | 结果 |
| --- | --- | --- | --- |
| PHP-FPM | PHP 8.2 | 非协程、非 FrankenPHP | 43/43 PASS |
| Octane + RoadRunner | PHP 8.3 CLI | `inSwooleCoroutine=false` | 43/43 PASS |
| Octane + Swoole | PHP 8.3.38 ZTS + swoole 6.3.2 | 协程内 `cid=1`、`inSwooleCoroutine=true` | 43/43 PASS |
| Octane + FrankenPHP | FrankenPHP 1.12.6（内嵌 PHP 8.5.9 ZTS） | `PHP_SAPI=frankenphp`、`isFrankenPHP=true` | 43/43 PASS |

> 验证说明：Swoole 在 ZTS 构建下实测可用；请求隔离测试中 Swoole 的 Redis 对象按 worker 进程复用、FrankenPHP 按 worker 线程共享，均符合各自模型且无注入串话 / Context 残留。最高优先级的校验异常锁泄漏修复（H2）在 Swoole 协程 Redis 与 FrankenPHP phpredis 两条分支下均已通过针对性回归。若声明使用 OpenSwoole，请确保协程分支按 `openswoole` 扩展名识别（v2.0.8beta 已兼容）。

Redis 相关配置项（`config/annotation.php` 的 `redis.master`）：

| 配置项 | 默认值 | 说明 |
| --- | --- | --- |
| `timeout` | `5` | 连接超时（秒），协程客户端复用该值 |
| `read_timeout` / `write_timeout` | 与 `timeout` 相同 | phpredis 读写超时，避免僵死 socket 挂起 worker |
| `persistent` | `false` | 开启后使用 `pconnect`，FrankenPHP 长驻线程下复用连接 |
| `pool_size` | `32` | 协程 Redis 连接池上限（仅 Swoole 协程模式生效） |

> 协程模式注意：`Singleton` 按 coroutine id 分桶存储，请求结束（协程退出）时自动清理，不要在协程之间传递存储的对象引用；`Singleton::clear()` 只清理当前协程的数据。

### 6.2 命令速查

| 命令 | 作用 | 何时执行 |
|---|---|---|
| `php artisan annotation:version [--json]` | 查看当前安装包版本号（及 PHP/Laravel 要求） | 升级后确认版本、排查问题 |
| `php artisan annotation:config` | 发布 `config/annotation.php` | 首次安装 |
| `php artisan annotation:route` | 扫描控制器并生成路由缓存 | 修改注解后、发布前 |
| `php artisan annotation:node` | 生成菜单/权限节点到配置的驱动 | 节点变更后 |
| `php artisan annotation:node_store` | 创建节点数据表 | 首次使用节点功能 |
| `php artisan annotation:clear [--dry-run]` | 清理 `routes / proxies / inject / nodes` | 排查缓存问题、切换分支 |
| `php artisan annotation:verify [--limit=20]` | 临时目录重建并比对现有缓存，过期返回非 0 | CI、发布流水线 |

发布顺序建议：`annotation:route` → `route:cache` → 重启 FPM/Octane worker。`annotation:verify` 放在构建阶段，失败即阻断发布。


---

## 7. 代码贡献

- 作者主页：[Crastlin 博客主页](https://learnku.com/blog/Crastlin)
- 邮箱：crastlin@163.com

## 8. 使用必读

> **使用此插件请遵守法律法规，请勿在非法和违法应用中使用；由此产生的一切后果和法律责任均与作者无关！**

---

## 9. 常见问题

**Q1：改了注解，访问路由仍是旧行为？**
依次检查：是否执行了 `annotation:route`；是否启用了 `route:cache`（需重新 `route:cache`）；Octane 是否重启 worker；最后用 `annotation:verify` 确认缓存是否最新。

**Q2：日志出现 `Invalid route action: [App\Http\Controllers\xxx]`？**
旧版本用裸方法名作为 action，方法名与全局类同名（如 `redis`）时会被 Laravel 误判为 invokable。v2.0.8beta 起改为显式 `Class@method`，升级后执行一次 `annotation:route` 即可。

**Q3：没有安装 Redis 扩展可以使用吗？**
可以。路由、注入、验证、菜单注解均不依赖 Redis；只有 `#[SyncLock]`、`#[SyncLockByToken]` 与直接使用 `RedisClient` 时需要 `ext-redis`（已改为 `suggest`）。缺失时会抛出明确异常，而不是类不存在错误。

**Q4：Octane 下 `Singleton` 为什么不能跨请求保留数据？**
`Singleton` 定位是 worker 级存储而非全局存储。RoadRunner/FPM 每个 worker 复用一份；Swoole 开启协程时按 coroutine id 隔离，协程结束即释放。请求级状态请使用 `Context`。

**Q5：`#[Between(ruleValue: '1,2')]` 为什么不是限制 1~2 位？**
它沿用 Laravel `between` 的数值大小语义。限制位数请用 `#[DigitsBetween]`，例如 `#[DigitsBetween(ruleValue: '1,2')]`。

**Q6：`#[Group]` 生成的路径顺序和预期不一致？**
方法级 `#[Group]` 前缀排在类级前缀之前，例如 `method-scope/basic/...`。需要固定顺序时，建议只在一处声明前缀。

**Q7：资源控制器修改后不生效？**
v2.0.8beta 起资源路由缓存也会校验 `mtime + md5_file`；更早版本请手动执行 `annotation:route`，或升级后清理一次缓存。另请确认类级 `#[Group]` 的 prefix 现会拼进资源 URI（见 2.4）。

**Q8：生成缓存目录权限报错？**
`annotation_path`（默认 `data`）需要对 Web 用户与 CLI 用户都可写；容器部署时注意 UID 一致，否则会出现 CLI 生成、FPM 不可读（或反之）。

**Q9：生产环境要不要开启 `auto_create_case`？**
不建议。生产应关闭自动创建，在发布流程中显式执行 `annotation:route` 并配合 `annotation:verify`；自动创建只适合开发环境。

**Q10：从 v1 升级需要注意什么？**
v2 要求 PHP ≥ 8.2、Laravel ≥ 12，命名空间统一为 `Crastlin\LaravelAnnotation`，注解类由注释式改为原生 Attribute。迁移步骤见下一节。

---

## 10. 版本与升级

### 10.1 版本要求

| 版本 | PHP | Laravel | 说明 |
|---|---|---|---|
| v2.0.8beta（当前） | ≥ 8.2 | ≥ 12.0 | 在 v2.0.7beta 基础上修复锁泄漏、资源路由分组、多模块 fallback、注入类型转换，新增 `annotation:version`，兼容 OpenSwoole，并完成四种运行时回归 |
| v2.0.7beta | ≥ 8.2 | ≥ 12.0 | 路由缓存双校验、`Fallback`/`name`、Octane/FrankenPHP 适配、Context Facade（commit `dc0c13e`，审计基线） |
| v2.0.6 | ≥ 8.2 | `^v12.77.0` | Octane/FrankenPHP 初版适配、Context Facade |
| v1.x | 7.x | 5.8 | 注释式注解，已停止维护 |

> 说明：审计基线为 Packagist 的 `v2.0.7beta`（commit `dc0c13e`）。当前优化版在其基础上完成下列修复并发布为 `v2.0.8beta`，已通过 PHP-FPM、Octane + RoadRunner、Octane + Swoole（含 ZTS）、Octane + FrankenPHP 四种运行时的回归测试（见 6.1）。可用 `php artisan annotation:version` 查看已安装版本。

### 10.2 v2.0.7beta → v2.0.8beta 变更

- 拦截/锁：校验异常时锁未释放（H2）已修复——验证与回调统一纳入 `try/finally`，异常路径必释放锁。
- 路由：`#[Fallback]` 之前未生效且多模块冲突，现改为全局唯一并写入 `GlobalFallback/route.php`；`name:` 参数被忽略已修复；资源路由现继承类级 `#[Group]` 的 prefix/domain/middleware；同一秒内修改控制器导致缓存不更新、资源路由缓存永不失效已修复。
- 命令：`annotation:clear` 现同时清理 Laravel 编译路由缓存；新增 `annotation:verify` 便于 CI 校验缓存新鲜度；新增 `annotation:version [--json]` 查询当前安装包版本（版本号由 `Version::VERSION` 单一来源维护）。
- 注入：开启 `auto_conversion_type` 时，`gettype()` 归一化后比较，`int` / `float` / `bool` 值不再被错误清零。
- Redis/运行时：兼容 OpenSwoole；`getInstance()` 透传旧 `\Redis` 方法（BC）；缓存 key 纳入完整凭据；连接、读写超时与协程池健康检查完善。
- 依赖：`laravel/framework` 放宽到 `^12.0`；`ext-redis` 改为 `suggest`（仅锁、节点缓存与 `RedisClient` 需要）。
- 兼容：旧缓存（无 `hash`、`resources` 为纯列表）仍可读取，首次 `annotation:route` 后自动升级格式。
- 已知限制（暂缓，非缺陷）：fallback 无元数据时未知路径的 404 仍会触发一次全量重扫（M12，因全局唯一后行为确定、改动元数据有缓存陈旧风险，暂缓）；`__invoke` 直调路径下 `SyncLock` 不生效（M14，属设计层重构，超出安全补丁范围）。

**升级步骤：**

```shell
composer update crastlin/laravel-annotation_v2 -W
php artisan annotation:clear
php artisan annotation:route
php artisan annotation:verify
php artisan optimize:clear   # 如启用了 route/config 缓存
```

### 10.3 v1 → v2 迁移要点

1. PHP 升到 8.2+、Laravel 升到 12+，改用原生 Attribute 写法。
2. 命名空间由旧包改为 `Crastlin\LaravelAnnotation`，注解类名按第 2、4、5 节替换。
3. 重新发布配置：`php artisan annotation:config`，按需调整 `annotation_path`、`route.namespace`、`node`、`redis`。
4. 重新生成全部缓存：`annotation:route`、`annotation:node`，并执行一次 `annotation:verify`。
5. 旧版注释式注解不会自动迁移，需按控制器逐个替换；建议先在分支上跑通路由清单再合并。
