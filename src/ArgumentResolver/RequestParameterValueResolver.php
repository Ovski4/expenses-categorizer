<?php

namespace App\ArgumentResolver;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

class RequestParameterValueResolver implements ValueResolverInterface
{
    /**
     * @return iterable<int, bool|string>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        $argumentName = $argument->getName();

        if (
            !$argument->isNullable()
            || !in_array($argument->getType(), ['bool', 'string'])
            || (!$request->query->has($argumentName) && !$request->request->has($argumentName))
        ) {
            return [];
        }

        $value = $request->query->has($argumentName)
            ? $request->query->get($argumentName)
            : $request->request->get($argumentName)
        ;

        return ['bool' === $argument->getType() ? boolval($value) : strval($value)];
    }
}
