<?php

declare(strict_types=1);

use Spatie\TypeScriptTransformer\Data\TransformationContext;
use Spatie\TypeScriptTransformer\PhpNodes\PhpClassNode;
use Spatie\TypeScriptTransformer\Transformed\Transformed;
use Spatie\TypeScriptTransformer\Transformed\Untransformable;
use Spatie\TypeScriptTransformer\Transformers\EnumTransformer;
use Spatie\TypeScriptTransformer\TypeScriptNodes\TypeScriptNode;
use Spatie\TypeScriptTransformer\TypeScriptNodes\TypeScriptRaw;

final class ConstObjectTransformer extends EnumTransformer
{
    public function transform(PhpClassNode $phpClassNode, TransformationContext $context): Transformed|Untransformable
    {
        $type = parent::transform($phpClassNode, $context);

        return $type instanceof Transformed ? $type->nameAs($context->name) : $type;
    }

    protected function transformAsUnion(string $name, array $cases): TypeScriptNode
    {
        $lines = ["export const {$name} = {"];
        foreach ($cases as $case) {
            $value = json_encode($case['value'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $lines[] = "    {$case['name']}: {$value},";
        }
        $lines[] = '} as const;';
        $lines[] = "export type {$name} = (typeof {$name})[keyof typeof {$name}];";

        return new TypeScriptRaw(implode("\n", $lines)."\n");
    }
}
