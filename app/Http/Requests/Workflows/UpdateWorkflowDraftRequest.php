<?php

namespace App\Http\Requests\Workflows;

use App\Models\User;
use App\Models\Workflow;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class UpdateWorkflowDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $workflow = $this->route('workflow');

        return $user instanceof User
            && $workflow instanceof Workflow
            && $user->can('update', $workflow);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nodes' => ['required', 'array', 'min:1'],
            'nodes.*.node_key' => ['required', 'uuid'],
            'nodes.*.type' => ['required', 'string', 'in:trigger,action,end'],
            'nodes.*.configuration' => ['present', 'array'],
            'nodes.*.position' => ['required', 'array'],
            'nodes.*.position.x' => ['required', 'numeric'],
            'nodes.*.position.y' => ['required', 'numeric'],

            'edges' => ['present', 'array'],
            'edges.*.source_node_key' => ['required', 'uuid'],
            'edges.*.target_node_key' => ['required', 'uuid'],
            'edges.*.condition' => ['nullable', 'array'],
        ];
    }

    /**
     * @return array<int, Closure(Validator): void>
     */
    protected function after(): array
    {
        return [
            function (Validator $validator): void {
                $nodes = $this->input('nodes', []);
                $edges = $this->input('edges', []);

                $nodeKeys = collect(is_array($nodes) ? $nodes : [])
                    ->pluck('node_key')
                    ->filter()
                    ->values();

                if (! is_array($edges)) {
                    return;
                }

                foreach ($edges as $index => $edge) {
                    if (! is_array($edge)) {
                        continue;
                    }

                    if (
                        isset($edge['source_node_key']) &&
                        ! $nodeKeys->contains($edge['source_node_key'])
                    ) {
                        $validator->errors()->add(
                            "edges.{$index}.source_node_key",
                            'The source node does not exist in the submitted nodes.'
                        );
                    }

                    if (
                        isset($edge['target_node_key']) &&
                        ! $nodeKeys->contains($edge['target_node_key'])
                    ) {
                        $validator->errors()->add(
                            "edges.{$index}.target_node_key",
                            'The target node does not exist in the submitted nodes.'
                        );
                    }
                }
            },
        ];
    }
}
