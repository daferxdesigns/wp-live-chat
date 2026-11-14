import http from "node:http";
import fs from "node:fs";
import path from "node:path";

const root = process.cwd();
const port = 8787;
const types = {
  ".html": "text/html; charset=utf-8",
  ".css": "text/css; charset=utf-8",
  ".js": "text/javascript; charset=utf-8",
  ".json": "application/json; charset=utf-8",
  ".svg": "image/svg+xml"
};

http.createServer((req, res) => {
  const url = decodeURIComponent((req.url || "/").split("?")[0]);

  if (url === "/stub-ajax") {
    res.writeHead(200, { "content-type": "application/json" });
    res.end(JSON.stringify({
      success: true,
      data: { token: "a".repeat(32), status: "open", online: true, messages: [] }
    }));
    return;
  }

  const target = url === "/" ? "/preview/widget-test.html" : url;
  const file = path.join(root, target);

  if (!file.startsWith(root)) {
    res.writeHead(403);
    res.end("forbidden");
    return;
  }

  fs.readFile(file, (err, buffer) => {
    if (err) {
      res.writeHead(404, { "content-type": "text/plain" });
      res.end("not found: " + target);
      return;
    }
    res.writeHead(200, { "content-type": types[path.extname(file)] || "application/octet-stream" });
    res.end(buffer);
  });
}).listen(port, "127.0.0.1", () => {
  console.log("ready http://127.0.0.1:" + port + "/preview/widget-test.html");
});
