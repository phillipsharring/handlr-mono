<?php

namespace Handlr\Handlers;

use Handlr\Core\Request;
use Handlr\Validation\Validator;

class ValidatedInputFactory
{
    public function __construct(private Validator $validator) {}

    public function makeValidatedInput(
        Request $request,
        string $inputClass,
        ?string $validationMethod = null,
        array $additionalData = []
    ): array {
        // Precedence, lowest to highest: body, route params, additional data.
        // Route params beat the body because route policies authorize the id
        // in the URL; if the body could override it, a handler would act on a
        // record nobody authorized (PATCH /things/{mine} with {"id": "{yours}"}).
        // additionalData wins over both: server-set values like user_id from
        // the auth context. `+` keeps the route param on a clash and puts the
        // route params first, then the body's other fields.
        $data = array_merge(
            $request->getRouteParams() + $request->getParsedBody(),
            $additionalData
        );

        /** @var HandlerInput $input */
        $input = new $inputClass($data, $this->validator);

        $errors = [];

        if ($validationMethod) {
            $errors = $input->$validationMethod();
        }

        return [$input, $errors];
    }
}
