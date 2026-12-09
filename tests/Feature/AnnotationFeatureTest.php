<?php

namespace Tests\Feature;

use Tests\TestCase;

class AnnotationFeatureTest extends TestCase
{
    public function test_basic_get_route(): void
    {
        $this->get('/api/ping')->assertOk()->assertJson(['ok' => true, 'action' => 'ping']);
    }

    public function test_autowired_service_property(): void
    {
        $this->get('/any/raw')->assertOk()->assertJson(['raw' => 'any']);
    }

    public function test_property_injection_with_middleware(): void
    {
        $res = $this->withHeader('token', 'abc123')->get('/di/props?name=John');
        $res->assertOk();
        $res->assertJson([
            'app' => 'Laravel',
            'env' => 'testing',
            'token' => 'abc123',
            'name' => 'John',
            'service' => 'user:abc123',
            'sum' => 3,
        ]);
    }

    public function test_missing_config_value_string_property(): void
    {
        $this->withHeader('token', 't')->get('/di/missing')->assertOk()->assertJson(['missing' => '']);
    }

    public function test_method_autowired_injection(): void
    {
        // BeanController has no middleware binding "header.token", so the fallback is empty.
        // DiController's TokenCheck middleware binds it and is covered in test_property_injection_with_middleware.
        $this->withHeader('token', 'mytoken')->get('/bean/setter')->assertOk()->assertJson(['value' => '']);
    }

    public function test_public_property_value_injection(): void
    {
        $this->get('/bean/plain')->assertOk()->assertJson(['name' => 'Laravel']);
    }

    public function test_direct_autowired_property(): void
    {
        $this->get('/direct/bean')->assertOk()->assertJson(['name' => 'Laravel']);
    }

    public function test_resource_routes(): void
    {
        $this->get('/articles')->assertOk()->assertJson(['resource' => 'index']);
        $this->get('/articles/9')->assertOk()->assertJson(['resource' => 'show', 'id' => 9]);
    }

    public function test_route_method_validation(): void
    {
        $this->post('/api/submit', [])->assertJson(['code' => 500]);
        $this->post('/api/submit', ['message' => 'hi'])->assertOk();
    }

    public function test_route_multi_validation(): void
    {
        $this->post('/api/multi', [])->assertJson(['code' => 500]);
        $this->post('/api/multi', ['username' => 'demo', 'message' => 'hi'])->assertOk();
    }

    public function test_parameter_independent_validation(): void
    {
        $this->post('/api/indep', [])->assertJson(['code' => 500]);
        $this->post('/api/indep', ['username' => 'demo'])->assertOk();
    }

    public function test_custom_validator_class(): void
    {
        $this->post('/api/custom', ['username' => 'demo', 'message' => '<script>x</script>'])->assertJson(['code' => 500]);
        $this->post('/api/custom', ['username' => 'demo', 'message' => 'safe'])->assertOk();
    }

    public function test_where_numeric_route(): void
    {
        $this->get('/api/number/12')->assertOk()->assertJson(['number' => 12]);
        $this->get('/api/number/abc')->assertNotFound();
    }

    public function test_parameter_between_validation(): void
    {
        // Without an "integer/numeric" rule Laravel's between checks string length,
        // so use a 3-character value to fail the 1..2 range.
        $this->get('/di/param/123')->assertJson(['code' => 500]);
        $this->get('/di/param/1')->assertOk()->assertJson(['id' => 1]);
    }

    public function test_lock_released_after_exception(): void
    {
        // first call throws, lock (expire 5s) must be released so second call is not blocked
        $this->get('/lock/fail')->assertStatus(500);
        $this->get('/lock/fail')->assertStatus(500);
    }

    public function test_unknown_route_is_404_without_error(): void
    {
        $this->get('/totally/unknown/path')->assertNotFound();
    }
}
