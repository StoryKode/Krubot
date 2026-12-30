<?php

namespace KrubiK\Routing;
/*
| Krubot BotEngine: The Architect's Lexicon [×vRC.9×] 🚀📜
|--------------------------------------------------------------------------
| This is **a Playground For Mastery**, a laboratory of ***Software Dev Artistry***;
| not a weapon for production's final battles.
|
| Our Bond: ***"Rebuilding The Rebellion"*** Within S.N.P. (The Foundation of Pure Power & Revel).
| Your Mandate [MIT]: Deconstruct Krubot. Command it. Master it. You are The Architect Now!
|
| *Go build something revolutionary!* 💜⚡️
*/

/**
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
class RouteBox
{
    /** @var Route[] */
    protected array $routes = [];

    public function __construct(array $routes)
    {
        $this->routes = $routes;
    }

    /**
     * Apply middleware to ALL routes in this group.
    */
    public function middleware(string|array $middleware): self
    {
        foreach ($this->routes as $route) {
            $route->middleware($middleware);
        }
        return $this;
    }

    /**
     * Apply tag to ALL routes in this group.
    */
    public function tag(string $tag): self
    {
        foreach ($this->routes as $route) {
            $route->tag($tag);
        }
        return $this;
    }
    
    /**
     * Scope logic (Mock for now, can be expanded for Chat Types).
    */
    public function scope(mixed $scope): self
    {
        // Implementation depends on Scope logic requirements
        return $this;
    }

    /**
     * Apply platform restrictions to all routes within the group box.
     * Directly delegates to Route::platforms() for O(1) dispatch checks.
    */
    public function platforms(string|array|Platform $platforms): self
    {
        foreach ($this->routes as $route) {
            $route->platforms($platforms);
        }

        return $this;
    }

    /**
     * Expose underlying Route instances when direct inspection is needed.
     *
     * @return Route[]
    */
    public function getRoutes(): array
    {
        return $this->routes;
    }
}
