=== LearnPress Custom Enhancer ===
Contributors: sinhvien
Tags: learnpress, notification, shortcode, custom css, elearning
Requires at least: 5.8
Tested up to: 6.5
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later

Tăng cường LearnPress với thanh thông báo học viên, shortcode thống kê khóa học, và custom CSS.

== Description ==

Plugin add-on cho LearnPress gồm 3 tính năng:

**Yêu cầu 1: Notification Bar**
Thanh thông báo ở đầu trang khóa học:
- Đã đăng nhập: "Chào [Tên], bạn đã sẵn sàng bắt đầu bài học hôm nay chưa?"
- Chưa đăng nhập: "Đăng nhập để lưu tiến độ học tập!"

**Yêu cầu 2: Shortcode [lp_course_info id="xxx"]**
Hiển thị thống kê chi tiết khóa học:
- Số bài học
- Thời gian dự kiến
- Trạng thái user (Đã đăng ký / Chưa đăng ký / Đã hoàn thành)

**Yêu cầu 3: Custom CSS**
Đổi màu nút Enroll (Cam #E65100) và Finish Course (Xanh lá #2E7D32).

== Installation ==

1. Upload file zip qua Plugins → Add New → Upload Plugin
2. Kích hoạt plugin
3. LearnPress phải được cài và kích hoạt trước

== Usage ==

Shortcode: [lp_course_info id="ID_KHOA_HOC"]
Ví dụ: [lp_course_info id="15"]
Tùy chọn: [lp_course_info id="15" show_title="no"]

== Changelog ==
= 1.0.0 =
* Ra mắt lần đầu
