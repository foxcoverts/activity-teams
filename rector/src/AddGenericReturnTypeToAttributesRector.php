<?php

declare(strict_types=1);

namespace App\Rector;

use App\Rector\Tests\AddGenericReturnTypeToAttributesRectorTest;
use Illuminate\Database\Eloquent\Casts\Attribute;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\PhpDocParser\Ast\PhpDoc\ReturnTagValueNode;
use PHPStan\PhpDocParser\Ast\Type\GenericTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;
use PHPStan\Type\MixedType;
use PHPStan\Type\Type;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfoFactory;
use Rector\BetterPhpDocParser\ValueObject\Type\FullyQualifiedIdentifierTypeNode;
use Rector\Comments\NodeDocBlock\DocBlockUpdater;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\Rector\AbstractRector;
use Rector\StaticTypeMapper\StaticTypeMapper;
use Rector\StaticTypeMapper\ValueObject\Type\AliasedObjectType;
use Rector\StaticTypeMapper\ValueObject\Type\ShortenedObjectType;
use Symplify\RuleDocGenerator\ValueObject\CodeSample\CodeSample;
use Symplify\RuleDocGenerator\ValueObject\RuleDefinition;

/**
 * Adds `@return Attribute<TGet, TSet>` to Eloquent accessors and mutators, taking TGet from the getter's
 * native return type and TSet from the setter's native parameter type, with `never` for a missing side.
 * Skips the method when either closure is untyped, since inferred types are too precise for a docblock.
 *
 * @see AddGenericReturnTypeToAttributesRectorTest
 */
final class AddGenericReturnTypeToAttributesRector extends AbstractRector
{
    private const string ATTRIBUTE = Attribute::class;

    public function __construct(
        private readonly PhpDocInfoFactory $phpDocInfoFactory,
        private readonly DocBlockUpdater $docBlockUpdater,
        private readonly BetterNodeFinder $betterNodeFinder,
        private readonly StaticTypeMapper $staticTypeMapper,
    ) {}

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Add generic return type to Eloquent attribute accessors and mutators', [
            new CodeSample(
                <<<'CODE_SAMPLE'
                    protected function fullName(): Attribute
                    {
                        return Attribute::make(get: fn (): string => $this->first.' '.$this->last);
                    }
                    CODE_SAMPLE,
                <<<'CODE_SAMPLE'
                    /**
                     * @return \Illuminate\Database\Eloquent\Casts\Attribute<string, never>
                     */
                    protected function fullName(): Attribute
                    {
                        return Attribute::make(get: fn (): string => $this->first.' '.$this->last);
                    }
                    CODE_SAMPLE,
            ),
        ]);
    }

    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [ClassMethod::class];
    }

    /**
     * @param  ClassMethod  $node
     */
    public function refactor(Node $node): ?Node
    {
        if (! $node->returnType instanceof Node || ! $this->isName($node->returnType, self::ATTRIBUTE)) {
            return null;
        }

        $phpDocInfo = $this->phpDocInfoFactory->createFromNodeOrEmpty($node);
        $returnTag = $phpDocInfo->getReturnTagValue();
        if ($returnTag instanceof ReturnTagValueNode && ! $this->isBareAttribute($node, $returnTag->type)) {
            return null;
        }

        $closures = $this->findClosures($node);
        if ($closures === null) {
            return null;
        }

        $getType = $closures['get'] instanceof Expr ? $this->resolveGetType($closures['get']) : new IdentifierTypeNode('never');
        $setType = $closures['set'] instanceof Expr ? $this->resolveSetType($closures['set']) : new IdentifierTypeNode('never');
        if (! $getType instanceof TypeNode || ! $setType instanceof TypeNode) {
            return null;
        }

        $genericTypeNode = new GenericTypeNode(new FullyQualifiedIdentifierTypeNode(self::ATTRIBUTE), [$getType, $setType]);
        if ($returnTag instanceof ReturnTagValueNode) {
            $returnTag->type = $genericTypeNode;
        } else {
            $phpDocInfo->addTagValueNode(new ReturnTagValueNode($genericTypeNode, ''));
        }

        $this->docBlockUpdater->updateRefactoredNodeWithPhpDocInfo($node);

        return $node;
    }

    private function isBareAttribute(ClassMethod $classMethod, TypeNode $typeNode): bool
    {
        if (! $typeNode instanceof IdentifierTypeNode) {
            return false;
        }

        $type = $this->staticTypeMapper->mapPHPStanPhpDocTypeNodeToPHPStanType($typeNode, $classMethod);
        if ($type instanceof ShortenedObjectType || $type instanceof AliasedObjectType) {
            return $type->getFullyQualifiedName() === self::ATTRIBUTE;
        }

        return $type->getObjectClassNames() === [self::ATTRIBUTE];
    }

    /**
     * @return array{get: Expr|null, set: Expr|null}|null
     */
    private function findClosures(ClassMethod $classMethod): ?array
    {
        $returns = $this->betterNodeFinder->findReturnsScoped($classMethod);
        if (count($returns) !== 1) {
            return null;
        }

        $expr = $returns[0]->expr;
        if ($expr instanceof New_ && $this->isName($expr->class, self::ATTRIBUTE)) {
            return $this->matchArgs($expr->getArgs(), ['get', 'set']);
        }

        if (! $expr instanceof StaticCall || ! $this->isName($expr->class, self::ATTRIBUTE)) {
            return null;
        }

        return match ($this->getName($expr->name)) {
            'make' => $this->matchArgs($expr->getArgs(), ['get', 'set']),
            'get' => $this->matchArgs($expr->getArgs(), ['get']),
            'set' => $this->matchArgs($expr->getArgs(), ['set']),
            default => null,
        };
    }

    /**
     * @param  array<Arg>  $args
     * @param  list<'get'|'set'>  $positions
     * @return array{get: Expr|null, set: Expr|null}|null
     */
    private function matchArgs(array $args, array $positions): ?array
    {
        $closures = ['get' => null, 'set' => null];
        foreach (array_values($args) as $index => $arg) {
            $name = $arg->name instanceof Node ? $arg->name->toString() : ($positions[$index] ?? null);
            if (! in_array($name, $positions, true)) {
                return null;
            }

            if (! $arg->value instanceof Closure && ! $arg->value instanceof ArrowFunction) {
                return null;
            }

            $closures[$name] = $arg->value;
        }

        return $closures['get'] === null && $closures['set'] === null ? null : $closures;
    }

    private function resolveGetType(Expr $closure): ?TypeNode
    {
        if (! $closure instanceof Closure && ! $closure instanceof ArrowFunction) {
            return null;
        }

        if (! $closure->returnType instanceof Node) {
            return null;
        }

        return $this->toDocType($this->staticTypeMapper->mapPhpParserNodePHPStanType($closure->returnType));
    }

    private function resolveSetType(Expr $closure): ?TypeNode
    {
        if (! $closure instanceof Closure && ! $closure instanceof ArrowFunction) {
            return null;
        }

        $param = $closure->params[0] ?? null;
        if ($param === null || ! $param->type instanceof Node) {
            return null;
        }

        return $this->toDocType($this->staticTypeMapper->mapPhpParserNodePHPStanType($param->type));
    }

    private function toDocType(Type $type): ?TypeNode
    {
        if ($type instanceof MixedType) {
            return null;
        }

        return $this->staticTypeMapper->mapPHPStanTypeToPHPStanPhpDocTypeNode($type);
    }
}
