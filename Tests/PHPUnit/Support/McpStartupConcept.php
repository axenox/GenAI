<?php
namespace axenox\GenAI\Tests\PHPUnit\Support;

use axenox\GenAI\AI\Tools\GetTimeTool;
use axenox\GenAI\Common\AbstractConcept;
use axenox\GenAI\Exceptions\AiConceptConfigurationError;
use exface\Core\CommonLogic\UxonObject;

/**
 * Exercises the real concept context and contributes a tool without persisted model access.
 */
class McpStartupConcept extends AbstractConcept
{
    private bool $requireUserPrompt = false;

    /**
     * {@inheritDoc}
     * @see AbstractConcept::getOutput()
     */
    protected function getOutput() : string
    {
        $prompt = $this->getPrompt();
        if ($this->requireUserPrompt && $prompt->getUserPrompt() === '') {
            throw new AiConceptConfigurationError($this, 'This concept requires a user prompt.');
        }
        return implode('|', [
            $this->getAgent()->getSelector()->toString(),
            $prompt->getUserPrompt() === '' ? 'no messages' : 'messages',
            $prompt->hasInputData() ? 'input' : 'no input',
            $prompt->isTriggeredOnPage() ? 'page' : 'no page',
            $prompt->getConversationUid() ?? 'no conversation'
        ]);
    }

    /**
     * {@inheritDoc}
     * @see AbstractConcept::getToolModels()
     */
    public function getToolModels() : array
    {
        return ['concept_time' => new UxonObject([
            'class' => GetTimeTool::class,
            'description' => 'Contributed by concept'
        ])];
    }

    /**
     * Enables a missing-context failure for the regression scenario.
     */
    protected function setRequireUserPrompt(bool $required) : self
    {
        $this->requireUserPrompt = $required;
        return $this;
    }
}
