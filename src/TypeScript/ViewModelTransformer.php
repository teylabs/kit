<?php

namespace Tey\Kit\TypeScript;

use PHPStan\PhpDocParser\Ast\Type\GenericTypeNode;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;
use Spatie\TypeScriptTransformer\Data\TransformationContext;
use Spatie\TypeScriptTransformer\PhpNodes\PhpClassNode;
use Spatie\TypeScriptTransformer\Transformed\Transformed;
use Spatie\TypeScriptTransformer\Transformed\Untransformable;
use Spatie\TypeScriptTransformer\Transformers\ClassTransformer;
use Spatie\TypeScriptTransformer\TypeResolvers\Data\ParsedClass;
use Spatie\TypeScriptTransformer\TypeScriptNodes\TypeScriptNode;
use Spatie\TypeScriptTransformer\TypeScriptNodes\TypeScriptObject;
use Spatie\TypeScriptTransformer\TypeScriptNodes\TypeScriptProperty;
use Spatie\TypeScriptTransformer\TypeScriptNodes\TypeScriptUnknown;
use Tey\Kit\Features\Core\ViewModels\ViewModel;

/**
 * Emits one TypeScript property per prop method of a ViewModel, typed from its return type (and its `@return` docblock for array shapes), so a page writes
 * `defineProps<EditClientViewModel>()` and restates nothing. Which methods are props is `ViewModel::propMethods()`, the rule `toArray()` uses at runtime, so the
 * generated type cannot describe a payload the server does not send. Register it before the attributed-class transformer, which would also match a ViewModel
 * and quietly emit `{}`. A development tool: the host registers it only where types are generated.
 *
 * An Inertia prop object is typed by what it resolves to, from a generic `@return`: `OptionalProp<T>` and `DeferProp<T>` give an optional `name?: T`, since
 * Inertia sends them only when asked (a partial reload, the deferred request); `MergeProp<T>`, `ScrollProp<T>`, `AlwaysProp<T>`, `OnceProp<T>` and
 * `LiveProp<T>` give `name: T`. Without the generic such a prop is `unknown`.
 *
 * A prop whose payload is another package's TypeScript type names it with `#[LiteralTypeScriptType('…')]` on the method, which wins over the return type and
 * docblock (an `OptionalProp<T>` `@return` still makes it optional): `#[LiteralTypeScriptType('import("@/components/feed/types").FeedNode[]')]`.
 */
class ViewModelTransformer extends ClassTransformer
{
    /** Inertia prop classes whose prop is absent until asked for. */
    private const ASKED = ['OptionalProp', 'DeferProp', 'LazyProp'];

    /** Inertia prop classes sent like a plain value. */
    private const SENT = ['MergeProp', 'ScrollProp', 'AlwaysProp', 'OnceProp', 'LiveProp'];

    /** Literal docblock types (`@return 'a'|'b'`) come out as literals, not `unknown` (LiteralTypesTranspiler). */
    public function __construct()
    {
        parent::__construct(transpilePhpStanTypeToTypeScriptTypeAction: new LiteralTypesTranspiler);
    }

    protected function shouldTransform(PhpClassNode $phpClassNode): bool
    {
        return ! $phpClassNode->isAbstract()
            && count($phpClassNode->getAttributes(TypeScript::class)) > 0
            && is_subclass_of($phpClassNode->getName(), ViewModel::class);
    }

    public function transform(PhpClassNode $phpClassNode, TransformationContext $context): Transformed|Untransformable
    {
        $transformed = parent::transform($phpClassNode, $context);

        if ($transformed instanceof Untransformable) {
            return $transformed;
        }

        $attribute = $phpClassNode->getAttributes(TypeScript::class)[0]->getRawArguments();

        if (($attribute['name'] ?? null) !== null) {
            $transformed->nameAs($attribute['name']);
        }

        return $transformed;
    }

    protected function getTypeScriptNode(PhpClassNode $phpClassNode, TransformationContext $context, ?ParsedClass $parsedClass = null): TypeScriptNode
    {
        $properties = [];

        foreach (ViewModel::propMethods($phpClassNode->getName()) as $name) {
            $method = $phpClassNode->getMethod($name);
            $annotation = $this->docTypeResolver->method($method)?->returnType;
            $reflection = new \ReflectionMethod($phpClassNode->getName(), $name);
            [$annotation, $optional] = self::unwrapProp($annotation, $reflection);
            $literal = $reflection->getAttributes(LiteralTypeScriptType::class)[0] ?? null;
            $type = match (true) {
                $literal !== null => $literal->newInstance()->getType($phpClassNode),
                $annotation !== null => $this->transpilePhpStanTypeToTypeScriptTypeAction->execute($annotation, $method->getDeclaringClass(), []),
                $method->getReturnType() !== null => $this->transpilePhpTypeNodeToTypeScriptTypeAction->execute($method->getReturnType(), $method->getDeclaringClass()),
                default => new TypeScriptUnknown,
            };
            $properties[] = new TypeScriptProperty($name, $type, $optional, true);
        }

        return new TypeScriptObject($properties);
    }

    /**
     * An Inertia prop's resolved type (`OptionalProp<T>` is T), and whether the prop is optional. Only Inertia's own classes: the method's declared return
     * type, which PHP resolved through the file's imports and aliases, must be `Inertia\…`; with no declared type, the docblock must name it fully
     * qualified. An app's own generic class of the same name is left as it is.
     *
     * @return array{0: ?TypeNode, 1: bool}
     */
    private static function unwrapProp(?TypeNode $type, \ReflectionMethod $method): array
    {
        if (! $type instanceof GenericTypeNode || count($type->genericTypes) !== 1) {
            return [$type, false];
        }
        $named = ltrim($type->type->name, '\\');
        $declared = $method->getReturnType() instanceof \ReflectionNamedType && ! $method->getReturnType()->isBuiltin() ? $method->getReturnType()->getName() : null;
        $class = $declared !== null ? $declared : $named;
        $short = substr(strrchr('\\'.$class, '\\'), 1);
        if (! str_starts_with($class, 'Inertia\\')) {
            return [$type, false];
        }
        $class = $short;

        return match (true) {
            in_array($class, self::ASKED, true) => [$type->genericTypes[0], true],
            in_array($class, self::SENT, true) => [$type->genericTypes[0], false],
            default => [$type, false],
        };
    }
}
