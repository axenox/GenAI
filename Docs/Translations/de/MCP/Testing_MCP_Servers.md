# MCP-Server testen

[English](../../../MCP/Testing_MCP_Servers.md)

Mit MCP Inspector prüfen Sie unabhängig von der IDE, welche Tools ein Endpoint anbietet.
Pfade und Endpoint-Konfiguration beschreibt [CLI-MCP-Server verwenden](Using_CLI_MCP_servers.md).

## Mit MCP Inspector testen

Vergleichen Sie vor der Installation die Ausgabe von `node -v` mit den
[aktuellen Inspector-Anforderungen](https://github.com/modelcontextprotocol/inspector/blob/main/docs/v1-to-v2-migration.md#requirements).
Führen Sie diese PowerShell-Befehle im **Stammverzeichnis der ExFace-Installation** aus und
passen Sie Skriptpfad, Selektor und Tool bei Bedarf an:

```powershell
npm install --global @modelcontextprotocol/inspector
mcp-inspector --cli php .\vendor\bin\mcp axenox.GenAI.ide_mcp_server --method tools/list --format json
mcp-inspector --cli php .\vendor\bin\mcp axenox.GenAI.ide_mcp_server --method tools/call --tool-name SearchModel --tool-arg search_query=AI_AGENT
```

Die interaktive Oberfläche öffnen Sie mit
`mcp-inspector php .\vendor\bin\mcp axenox.GenAI.ide_mcp_server`.
Um die Trennung zweier Endpoints zu prüfen, rufen Sie `tools/list` für beide Selektoren auf
und vergleichen jedes Ergebnis mit der jeweiligen Endpoint-Konfiguration.

Öffnen Sie nach einem Aufruf den Endpoint unter **Administration → AI → MCP Servers**: Aufruf und
Ergebnis erscheinen in der Konversationsübersicht. Siehe
[MCP-Server anlegen](Creating_MCP_servers.md#aufrufe-und-fehler-prüfen).

Entwickler finden die automatischen Tests unter [Automatische MCP-Tests](../Development/MCP/Automated_MCP_tests.md).
