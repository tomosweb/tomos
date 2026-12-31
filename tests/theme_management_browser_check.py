"""Real PHP endpoints, Chromium desktop/mobile viewports, isolated fixture only."""
import base64
import json
import shutil
import socket
import subprocess
import tempfile
import time
import urllib.request
import zipfile
from pathlib import Path

from playwright.sync_api import sync_playwright, expect

SOURCE = Path(__file__).resolve().parents[1]
OUT = SOURCE / "build" / "theme-management-browser"
OUT.mkdir(parents=True, exist_ok=True)
THEME = "tomos-browser-fixture"


def make_zip(path):
    entries = {
        "theme.json": json.dumps({
            "name": THEME, "display_name": "Browser fixture / 日本語テーマ",
            "version": "1.0.0", "description": "日本語と English の説明文",
            "author": "Tomos browser test"
        }, ensure_ascii=False),
        "templates/layout.html": '<!doctype html><html lang="{{ page.language }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body>{{{ page.body }}}</body></html>',
        "templates/page.html": '<article><h1>{{ page.title }}</h1>{{{ page.content }}}</article>',
        "templates/list.html": '<main><h1>{{ page.title }}</h1>{{{ list.pages }}}</main>',
        "assets/style.css": "body { color:#222; }",
        "preview.png": base64.b64decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII="),
        "README.md": "# Browser fixture\n",
        "LICENSE": "Test fixture\n",
    }
    with zipfile.ZipFile(path, "w", zipfile.ZIP_DEFLATED) as z:
        for name, data in entries.items():
            info = zipfile.ZipInfo(f"{THEME}/{name}")
            info.external_attr = 0o100644 << 16
            z.writestr(info, data)


def bounds(page, tag, width):
    # Check real layout boxes, not just the overflow-x hidden root.
    bad = page.evaluate("""() => {
        const w = window.innerWidth;
        return Array.from(document.querySelectorAll(
            'main.wrap, .theme-row, .theme-copy, .theme-actions button, .theme-add-entry a, .theme-add-entry p, input[type=file], .actions button, .actions a'
        )).filter(el => {
            const r = el.getBoundingClientRect();
            return r.width > 0 && r.height > 0 && (r.left < -1 || r.right > w + 1);
        }).map(el => ({tag:el.tagName, cls:el.className, text:el.textContent.slice(0,60), rect:el.getBoundingClientRect().toJSON()}));
    }""")
    assert not bad, f"{tag} {width}: controls clipped: {bad}"
    assert page.evaluate("document.documentElement.scrollWidth <= window.innerWidth + 1"), f"{tag}: horizontal overflow"
    page.screenshot(path=str(OUT / f"{width}-{tag}.png"), full_page=True)


def test_width(browser, width):
    with tempfile.TemporaryDirectory(prefix="tomos-theme-browser-") as tmp:
        root = Path(tmp) / "site"
        shutil.copytree(SOURCE, root, ignore=shutil.ignore_patterns(".git", "build", "node_modules", ".DS_Store"))
        for path in ("storage", "cache", "trash"):
            (root / path).mkdir(exist_ok=True)
        # Independent site config and credentials; never touch existing sites.
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            port = sock.getsockname()[1]
        base = f"http://127.0.0.1:{port}"
        subprocess.run(["php", "-r", r"""
            $root=$argv[1]; $config=require $root.'/config.sample.php';
            $config['site']['url']=$argv[2]; $config['site']['language']='en';
            $config['paths']['content_dir']=$root.'/content';
            $config['paths']['cache_dir']=$root.'/cache';
            $config['paths']['theme_dir']=$root.'/themes';
            $config['security']['post_password_hash']=password_hash('test-password',PASSWORD_DEFAULT);
            $config['security']['rate_limit_salt']=bin2hex(random_bytes(16));
            $config['setup_completed']=true;
            $config['theme']['name']='tomos-minimal';
            file_put_contents($root.'/config.php',"<?php\nreturn ".var_export($config,true).";\n");
        """, str(root), base], check=True)
        (root / "content" / "browser-english.md").write_text("---\ntitle: English browser fixture\nlanguage: en\n---\nEnglish fixture body\n", encoding="utf-8")
        (root / "content" / "browser-japanese.md").write_text("---\ntitle: 日本語の検証\nlanguage: ja\n---\n日本語の本文\n", encoding="utf-8")
        invalid = root / "themes" / "tomos-browser-invalid"
        invalid.mkdir()
        (invalid / "theme.json").write_text(json.dumps({"name":"tomos-browser-invalid","display_name":"Invalid fixture","version":"1.0.0"}))
        archive = Path(tmp) / "theme.zip"
        make_zip(archive)
        log = OUT / f"{width}-php.log"
        with log.open("w") as output:
            server = subprocess.Popen(["php", "-S", f"127.0.0.1:{port}", "-t", str(root)], cwd=root, stdout=output, stderr=subprocess.STDOUT)
            context = browser.new_context(viewport={"width": width, "height": 900 if width > 500 else 844}, is_mobile=width < 500, has_touch=width < 500, device_scale_factor=1)
            page = context.new_page()
            try:
                for _ in range(60):
                    try:
                        urllib.request.urlopen(base + "/", timeout=1).close()
                        break
                    except Exception:
                        time.sleep(.1)
                page.goto(base + "/post/")
                token = page.locator('input[name="_token"]').first.get_attribute("value")
                auth = context.request.post(base + "/post/", form={"action":"auth_gate_login","_token":token,"post_password":"test-password"})
                assert auth.ok and "submission_id" in auth.text(), "Post login failed"
                page.goto(base + "/post/theme/")
                entry = page.get_by_role("link", name="新しいテーマを追加")
                expect(entry).to_be_visible()
                expect(page.locator('input[name="theme_name"][value="tomos-minimal"]')).to_be_checked()
                assert page.locator('input[name="theme_name"][value="tomos-browser-invalid"]').count() == 0
                assert page.locator('button[name="delete_theme"][value="tomos-minimal"]').count() == 0
                details = page.locator(".theme-diagnostics").filter(has_text="templates/page.html")
                expect(details).not_to_have_attribute("open", "")
                details.locator("summary").click()
                expect(details.get_by_text("templates/page.html が見つかりません。")).to_be_visible()
                details.locator("summary").click()
                assert "assets/favicon.svg または assets/favicon.png がありません。" not in page.locator("main").inner_text()
                bounds(page, "list", width)
                entry.click()
                expect(page.get_by_role("heading", name="テーマの追加・更新")).to_be_visible()
                bounds(page, "upload", width)
                page.locator("#theme_zip").set_input_files(str(archive))
                page.get_by_role("button", name="確認へ進む").click()
                expect(page.get_by_text("公開サイトのデザインが切り替わります。", exact=False)).to_be_visible()
                bounds(page, "inspection", width)
                page.get_by_role("button", name="追加して使用する").click()
                expect(page.get_by_text("テーマを追加し、有効化しました。")).to_be_visible()
                bounds(page, "result", width)
                page.get_by_role("link", name="テーマ一覧へ戻る").click()
                expect(page.locator(f'input[name="theme_name"][value="{THEME}"]')).to_be_checked()
                assert page.locator(f'button[name="delete_theme"][value="{THEME}"]').count() == 0
                bounds(page, "registered", width)
                for route, lang, text in [("browser-english", "en", "English fixture body"), ("browser-japanese", "ja", "日本語の本文")]:
                    page.goto(base + "/" + route)
                    expect(page.locator("html")).to_have_attribute("lang", lang)
                    expect(page.get_by_text(text, exact=False)).to_be_visible()
                page.goto(base + "/post/theme/")
                page.locator('input[name="theme_name"][value="tomos-minimal"]').check()
                page.get_by_role("button", name="確認へ進む").click()
                bounds(page, "switch-confirm", width)
                page.get_by_role("button", name="変更する").click()
                expect(page.get_by_text("テーマを変更しました。")).to_be_visible()
                page.goto(base + "/post/theme/")
                expect(page.locator('input[name="theme_name"][value="tomos-minimal"]')).to_be_checked()
                page.locator(f'button[name="delete_theme"][value="{THEME}"]').click()
                page.get_by_role("button", name="削除する").click()
                expect(page.get_by_text("テーマを削除しました。")).to_be_visible()
                page.goto(base + "/post/theme/")
                assert page.locator(f'input[name="theme_name"][value="{THEME}"]').count() == 0
                print(f"PASS {width}px: registration, activation, language ja/en, switch, deletion", flush=True)
            except Exception:
                page.screenshot(path=str(OUT / f"{width}-failure.png"), full_page=True)
                raise
            finally:
                context.close()
                server.terminate()
                server.wait(timeout=10)


with sync_playwright() as p:
    browser = p.chromium.launch()
    try:
        for width in (1440, 390, 320):
            test_width(browser, width)
    finally:
        browser.close()
