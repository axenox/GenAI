# MCP-Server anlegen

[English](../../../MCP/Creating_MCP_servers.md)

Ein MCP-Server wird wie ein KI-Agent konfiguriert, spricht aber nicht mit einem LLM. Er stellt einem
KI-Assistenten in einer IDE eine Reihe von [Tools](../AI/Tools/index.md) bereit. Das LLM des
Assistenten entscheidet, wann es sie aufruft. Das große Ganze zeigt die [Übersicht](index.md).

## Endpoint anlegen

1. Öffnen Sie unter **Administration → AI** die Seite **MCP Servers** und erstellen Sie einen Server.
2. Fügen Sie eine Version hinzu und aktivieren Sie sie. Verwenden Sie den Prototyp
   `axenox/genai/AI/Agents/McpServer.php` und lassen Sie die Modellverbindung leer.
3. Konfigurieren Sie die Tools der Version (siehe unten).
4. Notieren Sie den vollständigen Alias des Servers, etwa `axenox.GenAI.ide_mcp_server`. Clients
   benötigen diesen Alias, nicht den Anzeigenamen - siehe [CLI-MCP-Server verwenden](Using_CLI_MCP_servers.md).

Wie bei Agenten sollten Änderungen an einer veröffentlichten Version in einer neuen Version erfolgen.
Starten Sie laufende MCP-Server nach Änderungen an Tools, Skills, Anweisungen oder der Version neu.

## Tools auswählen

Tools sind dieselben Prototypen, die auch Agenten verwenden. Tragen Sie sie unter `tools` in
`CONFIG_UXON` der Version ein und geben Sie jedem Tool bei Bedarf einen Namen und eine Beschreibung,
die dem Assistenten sagt, wann es nützlich ist. Beispiel für eine schreibgeschützte Modellsuche:

```json
{
  "tools": {
    "SearchModel": {
      "alias": "axenox.GenAI.ModelSearchTool",
      "description": "Searches model components and their usages."
    }
  }
}
```

Alternativ - oder zusätzlich - weisen Sie der Version [Skills](../AI/Skills/index.md) zu. Ein
MCP-Server verwendet die **Tools** seiner Skills, auch verschachtelte. Ihre Anweisungen und Concepts
verwendet er nicht. Ein direkt in der Version konfiguriertes Tool ersetzt ein gleichnamiges Skill-Tool.

Tools laufen mit den Berechtigungen des Betriebssystembenutzers, unter dem der MCP-Server läuft.
Bieten Sie nur Tools an, die dieser Benutzer verwenden darf, und bevorzugen Sie für Assistenten
schreibgeschützte Tools.

## Anweisungen schreiben

Wie Agenten brauchen auch MCP-Server gute Anweisungen. Schreiben Sie sie als Markdown in das Feld
**Instructions** der Version: Erklären Sie, wofür die Tools gedacht sind, in welcher Reihenfolge man
sie verwendet und was zu vermeiden ist. Der Client gibt den Text unverändert an seinen Assistenten weiter.

Anders als Agenten-Anweisungen sind sie **statischer Text**: [Concepts](../AI/Concepts/index.md) und
`[#Platzhalter#]` werden nicht aufgelöst. Schreiben Sie keine Geheimnisse hinein - jeder Client sieht den Text.

## Aufrufe in Konversationen gruppieren

Jeder Aufruf wird in einer Konversation festgehalten, damit Sie nachvollziehen können, was Assistenten
getan haben. Zeitlich nahe Aufrufe bilden eine Konversation. Optionale Eigenschaften in `CONFIG_UXON`
der Version ändern das:

| UXON-Eigenschaft | Standard | Bedeutung |
| --- | --- | --- |
| `conversation_inactivity_timeout_seconds` | `300` | Sekunden ohne Aufruf, nach denen eine neue Konversation beginnt. |
| `conversation_grouping_scope` | `"session"` | `"session"` hält die Aufrufe einer Client-Sitzung zusammen. `"user"` fasst auch Sitzungen desselben Benutzers zusammen, wodurch getrennte Clients und Chats vermischt werden können. |
| `devmode` | `false` | Kennzeichnet neue Konversationen als Entwicklungsaktivität, damit sie nicht in die Produktivstatistik eingehen. |

## Aufrufe und Fehler prüfen

Wählen Sie unter **Administration → AI → MCP Servers** den Endpoint und öffnen Sie **Details** für eine
Konversation. **Conversation** zeigt Nachrichten und Warnungen, **Tool calls** jeden Aufruf mit
Argumenten und Ergebnis. Ohne Chat-Kennung vom Client ist eine Konversation eine MCP-Sitzung, nicht
zwingend ein Chat in der IDE.

Schlägt ein Tool fehl, endet sein Ergebnis im Client mit `Log ID: xxx`. Suchen Sie diese ID im
Power-UI-Fehlermonitor, um die Details zu öffnen. Die ID gehört zu der Installation, in der der
MCP-Server läuft - eine Log-ID im Inhalt der HTTP-Antwort eines Webservices gehört dagegen zu diesem
entfernten Dienst.

Startet der Server gar nicht, zeigt die IDE in ihrer MCP-Ausgabe den Fehlertext und eine `Log ID`.
Verwenden Sie diese ID genauso im Fehlermonitor.

## Nächste Schritte

- [VS Code oder PhpStorm verbinden](Using_CLI_MCP_servers.md)
- [Endpoint mit MCP Inspector prüfen](Testing_MCP_Servers.md)
- [Wie MCP-Server intern funktionieren](../Development/MCP/index.md)
