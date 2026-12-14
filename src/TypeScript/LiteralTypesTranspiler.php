<?php

namespace Tey\Kit\TypeScript;

use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprFloatNode;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprIntegerNode;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprStringNode;
use PHPStan\PhpDocParser\Ast\Type\ConstTypeNode;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;
use Spatie\TypeScriptTransformer\Actions\TranspilePhpStanTypeToTypeScriptNodeAction;
use Spatie\TypeScriptTransformer\PhpNodes\PhpClassNode;
use Spatie\TypeScriptTransformer\TypeScriptNodes\TypeScriptLiteral;
use Spatie\TypeScriptTransformer\TypeScriptNodes\TypeScriptNode;

/**
 * Spatie's docblock transpiler, plus literal types: `'queued'|'running'`, `1|2` and `1.5` in a `@param`, `@var` or `@return` (anywhere, an array shape's
 * field included) come out as TypeScript literals instead of `unknown`. Everything else is the parent's.
 */
final class LiteralTypesTranspiler extends TranspilePhpStanTypeToTypeScriptNodeAction
{
    protected function resolve(TypeNode $type, ?PhpClassNode $phpClassNode): TypeScriptNode
    {
        if ($type instanceof ConstTypeNode) {
            $expr = $type->constExpr;
            $literal = match (true) {
                $expr instanceof ConstExprStringNode => new TypeScriptLiteral($expr->value),
                $expr instanceof ConstExprIntegerNode => new TypeScriptLiteral((int) $expr->value),
                $expr instanceof ConstExprFloatNode => new TypeScriptLiteral((float) $expr->value),
                default => null,
            };
            if ($literal !== null) {
                return $literal;
            }
        }

        return parent::resolve($type, $phpClassNode);
    }

    /**
     * A short class name resolves as PHP does: the file's imports, then its namespace (if it has one). The parent tries `class_exists()` first, so a global alias of the
     * same name (laravel-actions' `Action` facade, say) would win over `use Tey\Kit\…\Action;` and the reference would come out `undefined`.
     */
    protected function resolveClass(string $className, ?PhpClassNode $phpClassNode): ?string
    {
        if ($phpClassNode !== null && ! str_contains($className, '\\') && ! in_array($className, ['self', 'static', '$this'], true)) {
            $resolved = $this->findClassNameFqcnAction->execute($phpClassNode, $className);
            if ($resolved !== null && $resolved !== $className && (class_exists($resolved) || interface_exists($resolved))) {
                return $resolved;
            }
        }

        return parent::resolveClass($className, $phpClassNode);
    }
}
