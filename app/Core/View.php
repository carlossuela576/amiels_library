<?php
declare(strict_types=1);

namespace App\Core;

/**
 * PHP template renderer. Views live in app/Views; a view may call $this->layout('admin', [...]).
 * All variable output in templates must go through e().
 */
final class View
{
    private ?string $layout = null;
    private array $layoutData = [];
    private array $sections = [];
    private ?string $currentSection = null;

    public static function render(string $view, array $data = []): string
    {
        return (new self())->renderView($view, $data);
    }

    public function renderView(string $view, array $data): string
    {
        $content = $this->capture($view, $data);
        if ($this->layout !== null) {
            $layout = $this->layout;
            $this->layout = null;
            $data = array_merge($data, $this->layoutData, ['content' => $content]);
            return $this->renderView('layouts/' . $layout, $data);
        }
        return $content;
    }

    private function capture(string $view, array $data): string
    {
        $file = APP_PATH . '/Views/' . $view . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("View not found: $view");
        }
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            include $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }

    public function layout(string $name, array $data = []): void
    {
        $this->layout = $name;
        $this->layoutData = $data;
    }

    public function start(string $name): void
    {
        $this->currentSection = $name;
        ob_start();
    }

    public function stop(): void
    {
        $this->sections[$this->currentSection] = ($this->sections[$this->currentSection] ?? '') . ob_get_clean();
        $this->currentSection = null;
    }

    public function section(string $name): string
    {
        return $this->sections[$name] ?? '';
    }

    public function partial(string $view, array $data = []): string
    {
        return (new self())->capture('partials/' . $view, $data);
    }
}
