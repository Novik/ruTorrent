import { readFileSync } from "fs";

window.jQuery = window.$ = require("jquery");
for (const src of ["../lang/en.js", "../js/common.js", "../plugins/_noty/jquery.noty.js"]) {
  const script = document.createElement("script");
  script.textContent = readFileSync(src, "utf8");
  document.body.appendChild(script);
}

const notificationPlugin = $.noty;
const animationsOff = $.fx.off;

describe("repeated errors", () => {
  beforeEach(() => {
    jest.useFakeTimers();
    document.body.innerHTML = '<div id="lcont"></div>';
    window.theWebUI = { settings: {} };
    window.theConverter = { date: jest.fn().mockReturnValueOnce("first").mockReturnValueOnce("last").mockReturnValue("later") };
    $.fx.off = true;
  });

  afterEach(() => {
    $.noty = notificationPlugin;
    $.fx.off = animationsOff;
    $.fx.stop();
    jest.clearAllTimers();
    jest.useRealTimers();
    jest.restoreAllMocks();
  });

  it("updates a visible error and consecutive log entry immediately", () => {
    window.noty("<img src=x onerror=alert(1)>", "error");
    expect($("#lcont span").text()).toBe("[first] <img src=x onerror=alert(1)>");
    window.noty("<img src=x onerror=alert(1)>", "error");
    expect($(".noty_bar")).toHaveLength(1);
    expect($(".noty_text").text()).toBe("<img src=x onerror=alert(1)> ×2");
    expect($("#lcont span")).toHaveLength(1);
    expect($("#lcont span").text()).toBe("[last] <img src=x onerror=alert(1)> ×2");
    expect($(".noty_text img")).toHaveLength(0);
  });

  it("keeps a bottom-right notification in place on repeat", () => {
    window.noty("failure", "error");
    const bar = $(".noty_bar");
    bar.css("left", "17px");
    window.noty("failure", "error");
    expect(bar[0].style.left).toBe("17px");
  });

  it("starts a fresh notification after closing and a new log run after a different message", () => {
    window.noty("first", "error");
    $(".noty_bar").trigger("noty.close");
    window.noty("other", "error");
    window.noty("first", "error");
    expect($(".noty_bar")).toHaveLength(2);
    expect($("#lcont span")).toHaveLength(3);
    expect($(".noty_text").first().text()).toBe("first");
  });

  it("shows a fresh error while the previous notification is closing", () => {
    $.fx.off = false;
    window.noty("failure", "error");
    jest.advanceTimersByTime(5700);
    expect($(".noty_bar")).toHaveLength(1);

    window.noty("failure", "error");
    expect($(".noty_bar")).toHaveLength(2);
    jest.advanceTimersByTime(1000);
    expect($(".noty_bar")).toHaveLength(1);
    expect($(".noty_text").text()).toBe("failure");
    expect($("#lcont span").text()).toBe("[last] failure ×2");
  });

  it("finds an earlier visible error even after a different one", () => {
    jest.spyOn(Date.prototype, "getTime").mockReturnValue(12345);
    window.noty("first", "error");
    window.noty("second", "error");
    window.noty("first", "error");
    expect($(".noty_bar")).toHaveLength(2);
    expect($(".noty_text").last().text()).toBe("first ×2");
    expect($("#lcont span")).toHaveLength(3);
  });

  it("collapses consecutive errors in the log without the notification plugin", () => {
    delete $.noty;
    window.noty("failure", "error");
    window.noty("failure", "error");
    window.noty("failure", "error");
    expect($("#lcont span")).toHaveLength(1);
    expect($("#lcont span").text()).toBe("[later] failure ×3");
  });

  it.each(["success", "alert", "info"])("keeps repeated %s notices separate", (status) => {
    window.noty("notice", status);
    window.noty("notice", status);
    expect($(".noty_bar")).toHaveLength(2);
    expect($("#lcont span")).toHaveLength(2);
  });

  it.each([["error", "success"], ["success", "error"]])(
    "keeps notices separate for %s followed by %s with the same text",
    (first, second) => {
      window.noty("notice", first);
      window.noty("notice", second);
      expect($(".noty_bar.noty_error .noty_text").text()).toBe("notice");
      expect($(".noty_bar.noty_success .noty_text").text()).toBe("notice");
      expect($("#lcont span").get().map((entry) => entry.textContent)).toEqual(["[first] notice", "[last] notice"]);
    },
  );

  it("leaves a persistent bottom-left warning alone when an error repeats", () => {
    window.noty("notice", "success");
    $.noty({ text: "disk space", layout: "bottomLeft", type: "warning", timeout: false });
    window.noty("failure", "error");
    window.noty("failure", "error");
    expect($(".noty_layout_bottomLeft .noty_text").text()).toBe("disk space");
    expect($(".noty_layout_bottomRight.noty_error .noty_text").text()).toBe("failure ×2");
  });
});
