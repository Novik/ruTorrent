/*
 * PLUGIN RETRACKERS
 *
 * Vietnamese language file.
 *
 * Author: Ta Xuan Truong (truongtx8 AT gmail DOT com)
 */

 theUILang.retrackers		= "Đổi máy theo dõi";
 theUILang.retrackersAdd	= "Thêm thông báo";
 theUILang.retrackersDel	= "Bỏ thông báo";
 theUILang.dontAddToPrivate	= "Không áp dụng với torrent riêng tư";
 theUILang.addToBegin		= "Thêm thông báo từ đầu danh sách máy theo dõi";

 theUILang.retrackersSuppress = "Không gửi thông báo đến các trình theo dõi khớp mẫu";
 theUILang.retrackersSuppressPatterns = "Mẫu URL của các trình theo dõi cần tắt";
 theUILang.retrackersSuppressFailed = "Không áp dụng được tùy chọn tắt trình theo dõi.";
 theUILang.retrackersSuppressBusy = "Retrackers đang cập nhật torrent; chưa lưu cài đặt. Hãy thử lại sau giây lát.";
 theUILang.retrackersSuppressInvalid = "Không thể lưu cài đặt Retrackers. Hãy nhập tối đa 64 mẫu tắt trình theo dõi không rỗng, mỗi mẫu tối đa 256 byte và không chứa ký tự điều khiển.";
 theUILang.retrackersSuppressUnsupported = "Tắt trình theo dõi cần rTorrent 0.16.21 trở lên.";
 theUILang.retrackersSuppressRestart = "Sau khi khởi động lại rTorrent, các torrent được thêm trước khi mở lại ruTorrent, hoặc trước khi php/initplugins.php chạy nếu rTorrent khởi chạy nó, sẽ gửi thông báo đến các trình theo dõi khớp mẫu cho đến lúc đó.";

thePlugins.get("retrackers").langLoaded();
