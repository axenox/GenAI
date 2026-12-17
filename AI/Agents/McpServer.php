<?php
namespace axenox\GenAI\AI\Agents;

use axenox\GenAI\Common\AbstractAiTaskHandler;
use axenox\GenAI\Common\AiPrompt;
use axenox\GenAI\Common\ToolBox;
use axenox\GenAI\AI\Skills\GenericSkill;
use axenox\GenAI\Interfaces\AiPromptInterface;
use axenox\GenAI\Interfaces\AiTaskHandlerWithoutConnectionInterface;
use exface\Core\CommonLogic\UxonObject;
use exface\Core\Exceptions\InvalidArgumentException;
use GuzzleHttp\Psr7\ServerRequest;

/**
 * Exposes explicitly configured AI tools as an MCP endpoint without using an LLM.
 *
 * Write server-wide guidance in the endpoint version's Instructions field and configure tools
 * directly or assign skills. Skill instructions are appended to the server guidance.
 * Concepts are rendered at startup with no external chat, page or input data.
 * No model connection is used.
 * Calls are logged as MCP sessions, not external AI chats.
 * Use session grouping by default; user grouping can mix separate clients and chats.
 *
 * ## Example
 *
 * ```json
 * {
 *   "conversation_inactivity_timeout_seconds": 300,
 *   "conversation_grouping_scope": "session",
 *   "tools": {
 *     "search_model": {
 *       "alias": "axenox.GenAI.ModelSearchTool",
 *       "description": "Searches model components and their usages."
 *     }
 *   }
 * }
 *
 * ```
 *
 * @author Andrej Kabachnik
 */
class McpServer extends AbstractAiTaskHandler implements AiTaskHandlerWithoutConnectionInterface
{
    private ?string $instructions = null;

    private ?UxonObject $concepts = null;

    private ?AiPromptInterface $instructionPrompt = null;

    private ?GenericSkill $instructionSkill = null;

    private int $conversationInactivityTimeoutSeconds = 300;

    private string $conversationGroupingScope = 'session';

    private bool $devmode = false;

    /**
     * Share Markdown guidance with MCP clients.
     * 
     * Write this guidance in the endpoint version's Instructions field. Concepts are rendered
     * at startup. Use only context available on the server and no secrets.
     * 
     * @uxon-property instructions
     * @uxon-type string
     * 
     * @param string|null $instructions
     * @return self
     */
    protected function setInstructions(?string $instructions) : self
    {
        $this->instructions = trim($instructions ?? '') === '' ? null : $instructions;
        $this->instructionSkill = null;
        return $this;
    }

    /**
     * Configure concepts used as placeholders in server instructions.
     *
     * Concepts receive a startup prompt without chat messages, page or selected input data.
     *
     * @uxon-property concepts
     * @uxon-type \axenox\GenAI\Common\AbstractConcept
     * @uxon-template {"placeholder_name": {"alias": ""}}
     *
     * @param UxonObject $concepts
     * @return self
     */
    protected function setConcepts(UxonObject $concepts) : self
    {
        $this->concepts = $concepts;
        $this->instructionSkill = null;
        $this->tools = null;
        return $this;
    }

    /**
     * Returns rendered server guidance followed by the instructions of assigned skills.
     * 
     * @return string|null
     */
    public function getInstructions() : ?string
    {
        $instructions = $this->getInstructionSkill()->getInstructions();
        foreach ($this->getSkills() as $skill) {
            $skillText = $skill->getInstructions();
            if (trim($skillText) === '') {
                continue;
            }
            $instructions .= ($instructions === '' ? '' : "\n\n") . $skillText;
        }
        return $instructions === '' ? null : $instructions;
    }

    /**
     * Creates a rendering context without importing HTTP globals or external chat state.
     *
     * @return AiPromptInterface
     */
    private function getInstructionPrompt() : AiPromptInterface
    {
        if ($this->instructionPrompt === null) {
            $this->instructionPrompt = new AiPrompt($this->getWorkbench(), null, new ServerRequest('GET', '/'));
            $this->instructionPrompt->setParameter('messages', []);
        }
        return $this->instructionPrompt;
    }

    /**
     * Reuses skill concept rendering for the endpoint's own instructions and concept tools.
     *
     * @return GenericSkill
     */
    private function getInstructionSkill() : GenericSkill
    {
        if ($this->instructionSkill === null) {
            $this->instructionSkill = new GenericSkill(
                $this,
                $this->getInstructionPrompt(),
                'server',
                new UxonObject([
                    'instructions' => $this->instructions ?? '',
                    'concepts' => $this->concepts ?? new UxonObject()
                ])
            );
        }
        return $this->instructionSkill;
    }

    /**
     * {@inheritDoc}
     * @see AbstractAiTaskHandler::getSkills()
     */
    protected function getSkills() : array
    {
        $this->initSkills($this->getInstructionPrompt());
        return parent::getSkills();
    }

    /**
     * {@inheritDoc}
     * @see AbstractAiTaskHandler::configureAdditionalTools()
     */
    protected function configureAdditionalTools(ToolBox $toolBox) : array
    {
        $warnings = parent::configureAdditionalTools($toolBox);
        $skill = $this->getInstructionSkill();
        $toolBox->appendTools($skill->getTools(), 'endpoint concepts');
        return array_merge($warnings, $skill->getWarnings());
    }

    /**
     * Exclude this endpoint's new conversations from production statistics during testing.
     * Existing conversations retain their original development classification.
     * 
     * @uxon-property devmode
     * @uxon-type boolean
     * @uxon-default false
     * 
     * @param bool $enabled
     * @return self
     */
    public function setDevmode(bool $enabled) : self
    {
        $this->devmode = $enabled;
        return $this;
    }

    /**
     * Get Devmode.
     * 
     * @return bool
     */
    public function getDevmode() : bool
    {
        return $this->devmode;
    }

    /**
     * Start a new MCP conversation after this many seconds without a request.
     * Each request extends the window. An explicit client chat identifier disables expiry.
     * 
     * @uxon-property conversation_inactivity_timeout_seconds
     * @uxon-type integer
     * @uxon-default 300
     * 
     * @throws InvalidArgumentException
     * @param mixed $seconds
     * @return self
     */
    public function setConversationInactivityTimeoutSeconds($seconds) : self
    {
        if (filter_var($seconds, FILTER_VALIDATE_INT) === false || is_bool($seconds) || (int) $seconds <= 0) {
            throw new InvalidArgumentException('conversation_inactivity_timeout_seconds must be a positive integer.');
        }
        $this->conversationInactivityTimeoutSeconds = (int) $seconds;
        return $this;
    }

    /**
     * Get Conversation Inactivity Timeout Seconds.
     * 
     * @return int
     */
    public function getConversationInactivityTimeoutSeconds() : int
    {
        return $this->conversationInactivityTimeoutSeconds;
    }

    /**
     * Group calls within one MCP session, or across sessions for the authenticated user.
     * Exact endpoint version and user always separate conversations. User grouping can combine
     * concurrent clients and must not be interpreted as an exact external chat boundary.
     * 
     * @uxon-property conversation_grouping_scope
     * @uxon-type [session,user]
     * @uxon-default session
     * 
     * @throws InvalidArgumentException
     * @param string $scope
     * @return self
     */
    public function setConversationGroupingScope(string $scope) : self
    {
        if (!in_array($scope, ['session', 'user'], true)) {
            throw new InvalidArgumentException('conversation_grouping_scope must be session or user.');
        }
        $this->conversationGroupingScope = $scope;
        return $this;
    }

    /**
     * Get Conversation Grouping Scope.
     * 
     * @return string
     */
    public function getConversationGroupingScope() : string
    {
        return $this->conversationGroupingScope;
    }
}