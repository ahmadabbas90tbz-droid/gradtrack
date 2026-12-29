<?php

namespace App\Core;

class Router
{
    private array $routes = [];
    private array $middlewareMap = [];

    public function __construct()
    {
        $this->registerDefaultMiddlewares();
    }

    private function registerDefaultMiddlewares(): void
    {
        $this->middlewareMap = [
            'auth' => function () {
                if (!Auth::check()) {
                    Session::flash('error', 'Please log in to continue.');
                    Response::redirect('/login');
                }

                // Enforce real-time effective suspension check (including inherited supervisor suspension)
                $userId = Auth::id();
                if ($userId) {
                    $effective = \App\Services\SuspensionService::checkEffectiveAccess($userId);
                    if (!$effective['allowed']) {
                        $message = $effective['message'];
                        Auth::logout();
                        Session::flash('error', $message);
                        Response::redirect('/login');
                    }
                }
            },
            'guest' => function () {
                if (Auth::check()) {
                    Response::redirect('/dashboard');
                }
            },
            'admin' => function () {
                if (!Auth::check() || !Auth::isAdmin()) {
                    Response::error('Access forbidden: Administrator privileges required.', 403);
                }
            },
            'supervisor' => function () {
                if (!Auth::check() || !Auth::isSupervisor()) {
                    Response::error('Access forbidden: Supervisor privileges required.', 403);
                }
            },
            'student' => function () {
                if (!Auth::check() || !Auth::isStudent()) {
                    Response::error('Access forbidden: Student privileges required.', 403);
                }
            },
            'csrf' => function () {
                $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
                if (in_array(strtoupper($method), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
                    if (!Csrf::validate($token)) {
                        Response::error('CSRF token validation failed. Please refresh the page and try again.', 419);
                    }
                }
            },
        ];
    }

    public function get(string $path, callable|array $handler, array $middlewares = []): self
    {
        return $this->addRoute('GET', $path, $handler, $middlewares);
    }

    public function post(string $path, callable|array $handler, array $middlewares = ['csrf']): self
    {
        return $this->addRoute('POST', $path, $handler, $middlewares);
    }

    public function put(string $path, callable|array $handler, array $middlewares = ['csrf']): self
    {
        return $this->addRoute('PUT', $path, $handler, $middlewares);
    }

    public function patch(string $path, callable|array $handler, array $middlewares = ['csrf']): self
    {
        return $this->addRoute('PATCH', $path, $handler, $middlewares);
    }

    public function delete(string $path, callable|array $handler, array $middlewares = ['csrf']): self
    {
        return $this->addRoute('DELETE', $path, $handler, $middlewares);
    }

    private function addRoute(string $method, string $path, callable|array $handler, array $middlewares): self
    {
        $normalizedPath = '/' . trim($path, '/');
        if ($normalizedPath !== '/') {
            $normalizedPath = rtrim($normalizedPath, '/');
        }

        // Convert path parameter wildcards like {id} to regex
        $regex = preg_replace('/\{([a-zA-Z0-9_]+)\}/', '(?P<$1>[^/]+)', $normalizedPath);
        $regex = '#^' . $regex . '$#';

        $this->routes[] = [
            'method' => $method,
            'path' => $normalizedPath,
            'regex' => $regex,
            'handler' => $handler,
            'middlewares' => $middlewares,
        ];

        return $this;
    }

    public function dispatch(Request $request): void
    {
        $method = $request->method();
        $uri = $request->uri();
        if ($uri !== '/') {
            $uri = rtrim($uri, '/');
        }

        $matchedMethod = false;

        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $uri, $matches)) {
                if ($route['method'] !== $method) {
                    $matchedMethod = true;
                    continue;
                }

                // Execute route middlewares
                foreach ($route['middlewares'] as $mw) {
                    if (isset($this->middlewareMap[$mw])) {
                        call_user_func($this->middlewareMap[$mw]);
                    }
                }

                // Filter named parameters from regex matches
                $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);

                // Execute handler with safely resolved positional arguments
                $handler = $route['handler'];
                if (is_array($handler)) {
                    [$class, $action] = $handler;
                    $controller = new $class();
                    $args = $this->resolveArguments([$controller, $action], $request, $params);
                    call_user_func_array([$controller, $action], $args);
                } else {
                    $args = $this->resolveArguments($handler, $request, $params);
                    call_user_func_array($handler, $args);
                }
                return;
            }
        }

        if ($matchedMethod) {
            Response::error('405 Method Not Allowed', 405);
        } else {
            Response::error('404 Page Not Found', 404);
        }
    }

    /**
     * Resolve callable parameters cleanly to support both typed Request injection,
     * named URL parameters, and positional parameters without PHP 8 named argument exceptions.
     */
    private function resolveArguments(callable|array $callable, Request $request, array $params): array
    {
        try {
            if (is_array($callable)) {
                $reflector = new \ReflectionMethod($callable[0], $callable[1]);
            } elseif (is_object($callable) && !$callable instanceof \Closure) {
                $reflector = new \ReflectionMethod($callable, '__invoke');
            } else {
                $reflector = new \ReflectionFunction($callable);
            }

            $parameters = $reflector->getParameters();
            if (empty($parameters)) {
                return [];
            }

            $resolved = [];
            $positionalValues = array_values($params);
            $posIndex = 0;

            foreach ($parameters as $param) {
                $name = $param->getName();
                $type = $param->getType();
                $typeName = $type instanceof \ReflectionNamedType ? $type->getName() : null;

                // 1. If type is Request or param name is req/request
                if ($typeName === Request::class || is_subclass_of($typeName, Request::class) || in_array($name, ['req', 'request'], true)) {
                    $resolved[] = $request;
                    continue;
                }

                // 2. If param expects an array of all parameters (e.g. array $params)
                if ($typeName === 'array' && in_array($name, ['params', 'routeParams', 'args'], true)) {
                    $resolved[] = $params;
                    continue;
                }

                // 3. If exact named match exists in URL params (e.g. 'id' => '2')
                if (array_key_exists($name, $params)) {
                    $resolved[] = $params[$name];
                    continue;
                }

                // 4. Fallback to next positional URL param
                if (isset($positionalValues[$posIndex])) {
                    $resolved[] = $positionalValues[$posIndex++];
                    continue;
                }

                // 5. Default value if available
                if ($param->isDefaultValueAvailable()) {
                    $resolved[] = $param->getDefaultValue();
                    continue;
                }

                // 6. Nullable / fallback
                $resolved[] = $param->allowsNull() ? null : '';
            }

            return $resolved;
        } catch (\Throwable $e) {
            // Fallback to pure positional array if reflection encounters an unexpected error
            return array_merge([$request], array_values($params));
        }
    }
}
