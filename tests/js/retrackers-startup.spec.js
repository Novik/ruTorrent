import { readFileSync } from "fs";

function loadScript(source) {
  const script = document.createElement("script");
  script.textContent = source;
  document.body.appendChild(script);
}

test("the retrackers startup error waits for the plugin language", () => {
  window.$ = require("jquery");
  window.theUILang = {};
  window.$type = (value) => typeof value;
  window.GetActiveLanguage = () => "ru";
  window.noty = jest.fn();
  loadScript(readFileSync("../js/plugins.js", "utf8"));
  rPlugin.prototype.loadMainCSS = jest.fn();

  // What plugins/retrackers/init.php adds when the setting cannot be applied.
  const notice = 'thePlugins.get("retrackers").showError("theUILang.retrackersSuppressFailed");';
  const init = readFileSync("../plugins/retrackers/init.js", "utf8");
  jest.useFakeTimers();
  const schedule = window.setTimeout;
  // Browsers accept script strings in timers. Jest's fake timer expects a callback.
  const timer = jest.spyOn(window, "setTimeout").mockImplementation((handler, delay) =>
    schedule(typeof handler === "string" ? () => loadScript(handler) : handler, delay));
  const language = $.Deferred();
  const ajax = jest.spyOn($, "ajax").mockReturnValue(language.promise());
  try {
    loadScript(`(function () {
      var plugin = new rPlugin("retrackers", 5.1, "Novik", "", thePlugins.restictions.cantChangeOptions);
      ${notice}
      ${init}
    })();`);
    expect(ajax).toHaveBeenCalledWith(expect.objectContaining({ url: expect.stringContaining("plugins/retrackers/lang/ru.js") }));
    jest.advanceTimersByTime(1000);
    expect(noty).not.toHaveBeenCalled();

    loadScript(readFileSync("../plugins/retrackers/lang/ru.js", "utf8"));
    language.resolve();
    jest.advanceTimersByTime(1000);
    expect(noty.mock.calls).toEqual([["Не удалось применить настройку опроса трекеров.", "error"]]);
  } finally {
    ajax.mockRestore();
    timer.mockRestore();
    jest.useRealTimers();
  }
});
