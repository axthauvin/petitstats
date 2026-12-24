const test = require("node:test");
const assert = require("node:assert");
const fs = require("node:fs");
const path = require("node:path");

const root = path.join(__dirname, "..");
global.window = {};
eval(fs.readFileSync(path.join(root, "dashboard/src/assets/js/ai-snippets.js"), "utf8"));
const { AiSnippets } = window;
const setup = { endpoint: "https://stats.example.com/ai.php", site_id: "my_site", key: "secret-key" };

test("the code to copy reports every robot Petitstats knows", () => {
  const agents = fs.readFileSync(path.join(root, "src/Tracking/AiAgents.php"), "utf8");
  const tokens = [...agents.matchAll(/^ {8}\['[a-z-]+', '([^']+)', '/gm)].flatMap((match) => match[1].split("|"));
  assert.ok(tokens.length > 30);
  const robots = new RegExp(AiSnippets.ROBOTS, "i");
  for (const token of tokens) assert.match(token, robots);
});

test("people are not reported", () => {
  const robots = new RegExp(AiSnippets.ROBOTS, "i");
  for (const browser of [
    "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36 Edg/140.0.0.0",
    "Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1",
    "Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0",
  ]) assert.doesNotMatch(browser, robots);
});

test("each technology gives code with the address and key of the website", () => {
  for (const { id, steps } of AiSnippets.list()) {
    const code = steps(setup).map((step) => step.code || "").join("\n");
    for (const value of Object.values(setup)) assert.ok(code.includes(value), `${id} lacks ${value}`);
  }
  for (const value of Object.values(setup)) assert.ok(AiSnippets.agentPrompt(setup).includes(value));
});
