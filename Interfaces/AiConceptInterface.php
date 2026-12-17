<?php
namespace axenox\GenAI\Interfaces;
use exface\Core\CommonLogic\UxonObject;
use exface\Core\Interfaces\iCanBeConvertedToUxon;
use exface\Core\Interfaces\TemplateRenderers\PlaceholderResolverInterface;

/**
 * AI concepts are auto-generated pieces of AI prompts, that add knowledge about the environment around the conversation.
 * 
 * Technically, AI concepts are placeholder resolvers, configured in an agent, MCP server or skill.
 * They replace the respective placeholder in the prompt with a generated text in the context of the current
 * AI prompt. A concept has access to its task handler and prompt context.
 * MCP servers provide a startup prompt with no external chat messages, page or selected input data.
 * 
 * @author Andrej Kabachnik
 *
 */
interface AiConceptInterface extends PlaceholderResolverInterface, iCanBeConvertedToUxon
{
    public function getPlaceholder(): string;

    /**
     * Returns an array of tool UXONs suggested by this concept
     * 
     * @return UxonObject[]
     */
    public function getToolModels() : array;
}