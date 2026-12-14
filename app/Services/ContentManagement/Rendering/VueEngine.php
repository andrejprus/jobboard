<?php

namespace App\Services\ContentManagement\Rendering;

use App\Support\PageAddress;
use Illuminate\Contracts\View\Engine;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use LogicException;

final class VueEngine implements Engine
{
    private const VOID_TAGS = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr'];

    private array $views;

    public function __construct(private readonly ViewExpression $values)
    {
        $this->views = File::json(resource_path('rendering/views.generated.json'), JSON_THROW_ON_ERROR);
    }

    public function get($path, array $data = []): string
    {
        $view = Str::after(str_replace('\\', '/', $path), '/resources/views/');
        $html = $this->render($view, $data, '', true);

        if (str_starts_with($view, 'seo/')) {
            return '<?xml version="1.0" encoding="UTF-8"?>'."\n".$html;
        }

        return str_starts_with($html, '<html') ? "<!doctype html>\n".$html : $html;
    }

    private function render(string $file, array $values, string $slot, bool $root = false): string
    {
        $template = $this->views[$file] ?? throw new LogicException('Missing compiled Vue view '.$file);
        // Keep shared Laravel state and undeclared parent properties out of each component.
        $scope = ['$attrs' => [], '$slot' => $slot];
        foreach ($values as $name => $value) {
            $prop = str_contains($name, '-') ? Str::camel($name) : $name;
            if (in_array($prop, $template['props'], true)) {
                $scope[$prop] = $value;
            } elseif (! $root) {
                $scope['$attrs'][$name] = $value;
            }
        }

        return $this->children($template['nodes'], $scope);
    }

    private function children(array $nodes, array $scope): string
    {
        $html = '';
        foreach ($nodes as $node) {
            $html .= $this->node($node, $scope);
        }

        return $html;
    }

    private function node(array $op, array $scope): string
    {
        switch ($op[0]) {
            case 'text':
                return e($this->values->read($op[1], $scope));
            case 'html':
                return (string) $this->values->read($op[1], $scope);
            case 'slot':
                return $scope['$slot'];
            case 'group':
                return $this->children($op[1], $scope);
            case 'switch':
                $value = $scope[$op[1]] ?? null;

                return is_string($value) && isset($op[2][$value]) ? $this->node($op[2][$value], $scope) : '';
            case 'if':
                foreach (array_slice($op, 1) as [$condition, $branch]) {
                    if ($this->values->read($condition, $scope)) {
                        return $this->node($branch, $scope);
                    }
                }

                return '';
            case 'each':
                $html = '';
                foreach ($this->values->read($op[1], $scope) ?? [] as $key => $value) {
                    $scope[$op[2]] = $value;
                    if ($op[3] !== null) {
                        $scope[$op[3]] = $key;
                    }
                    $html .= $this->node($op[4], $scope);
                }

                return $html;
            case 'component':
                return $this->render($op[1], $this->attributes($op[2], $scope), $this->children($op[3], $scope));
            case 'tag':
                $html = '<'.$op[1];
                foreach ($this->attributes($op[2], $scope) as $key => $value) {
                    if ($value === null || $value === false) {
                        continue;
                    }
                    if ($key === 'href' && is_string($value) && in_array($op[1], ['a', 'link'], true)) {
                        $value = PageAddress::encode($value);
                    }
                    $html .= ' '.$key.($value === true ? '' : '="'.e($value).'"');
                }
                if (in_array($op[1], self::VOID_TAGS, true)) {
                    return $html.' />';
                }

                return $html.'>'.$this->children($op[3], $scope).'</'.$op[1].'>';
            default:
                throw new LogicException('Unknown view instruction');
        }
    }

    private function attributes(array $bindings, array $scope): array
    {
        if (! $bindings) {
            return [];
        }
        $attrs = [];
        foreach ($bindings as $name => $expr) {
            if ($name === '$attrs') {
                $extra = $scope['$attrs'];
                if (isset($extra['class'], $attrs['class'])) {
                    $extra['class'] = trim($attrs['class'].' '.$extra['class']);
                }
                $attrs = [...$attrs, ...$extra];
            } else {
                $attrs[$name] = $this->values->read($expr, $scope);
            }
        }

        return $attrs;
    }
}
