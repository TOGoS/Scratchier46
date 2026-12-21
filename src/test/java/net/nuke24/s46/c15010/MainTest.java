package net.nuke24.s46.c15010;

import java.io.ByteArrayInputStream;
import java.io.ByteArrayOutputStream;
import java.io.File;
import java.io.IOException;
import java.io.OutputStream;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;
import java.nio.file.Paths;
import java.nio.file.attribute.DosFileAttributeView;
import java.util.Comparator;
import java.util.stream.Stream;
import javax.xml.stream.XMLStreamException;
import junit.framework.TestCase;

public class MainTest extends TestCase {
	Path directory;
	
	@Override protected void setUp() throws Exception {
		directory = Files.createTempDirectory("c15010-test-");
	}
	
	@Override protected void tearDown() throws Exception {
		try( Stream<Path> paths = Files.walk(directory) ) {
			paths.sorted(Comparator.reverseOrder()).forEach(path -> {
				try {
					DosFileAttributeView dos = Files.getFileAttributeView(path, DosFileAttributeView.class);
					if( dos != null ) dos.setReadOnly(false);
					Files.delete(path);
				} catch( IOException e ) {
					throw new RuntimeException(e);
				}
			});
		}
	}
	
	void write(String name, String content) throws IOException {
		Files.write(directory.resolve(name), content.getBytes(StandardCharsets.UTF_8));
	}
	
	String read(String name) throws IOException {
		return new String(Files.readAllBytes(directory.resolve(name)), StandardCharsets.UTF_8);
	}
	
	String projectVersion(String name) throws Exception {
		POMXML pom = Main.readPom(directory.resolve(name));
		return pom.childText(pom.root, "version", true);
	}
	
	String pom() {
		return "<project xmlns='http://maven.apache.org/POM/4.0.0'>"+
			"<parent><groupId>example</groupId><version>9.9.9</version></parent>"+
			"<artifactId>app</artifactId><!-- keep -->"+
			"<version>1.0.1-SNAPSHOT</version>"+
			"<dependencies><dependency><version>8.0.0</version></dependency></dependencies></project>";
	}
	
	String aggregate(String dependencyVersion) {
		return "<project xmlns='http://maven.apache.org/POM/4.0.0'>"+
			"<groupId>example</groupId><artifactId>aggregate</artifactId><version>1.0.1-SNAPSHOT</version>"+
			"<dependencies><dependency><version>"+dependencyVersion+"</version>"+
			"<artifactId>app</artifactId><groupId>example</groupId></dependency>"+
			"<dependency><groupId>other</groupId><artifactId>app</artifactId>"+
			"<version>3.0.0</version></dependency></dependencies></project>";
	}
	
	public void testFromDoesNotCloseInputStream() throws Exception {
		class TrackingInputStream extends ByteArrayInputStream {
			boolean closed;
			
			TrackingInputStream(String xml) {
				super(xml.getBytes(StandardCharsets.UTF_8));
			}
			
			@Override public void close() throws IOException {
				closed = true;
				super.close();
			}
		}
		TrackingInputStream valid = new TrackingInputStream(pom());
		POMXML parsed = POMXML.from(valid);
		assertEquals("1.0.1-SNAPSHOT", parsed.childText(parsed.root, "version", true));
		assertFalse(valid.closed);
		valid.close();
		
		TrackingInputStream invalid = new TrackingInputStream("<project>");
		try {
			POMXML.from(invalid);
			fail("Expected XML error");
		} catch( XMLStreamException expected ) {
			assertFalse(invalid.closed);
		} finally {
			invalid.close();
		}
	}
	
	public void testSerializeWithVersionIsRepeatableAndLeavesStreamOpen() throws Exception {
		POMXML parsed = POMXML.from(new ByteArrayInputStream(pom().getBytes(StandardCharsets.UTF_8)));
		OutputStreamable contents = parsed.serializeWithVersion("2.0.0", null);
		class TrackingOutputStream extends ByteArrayOutputStream {
			boolean closed;
			
			@Override public void close() throws IOException {
				closed = true;
				super.close();
			}
		}
		TrackingOutputStream first = new TrackingOutputStream();
		contents.outputTo(first);
		assertFalse(first.closed);
		POMXML result = POMXML.from(new ByteArrayInputStream(first.toByteArray()));
		assertEquals("2.0.0", result.childText(result.root, "version", true));
		ByteArrayOutputStream second = new ByteArrayOutputStream();
		contents.outputTo(second);
		assertEquals(first.toString("UTF-8"), second.toString("UTF-8"));
	}
	
	public void testSerializationAndOutputErrorsAreDeferred() throws Exception {
		POMXML parsed = POMXML.from(new ByteArrayInputStream(
			"<project><version><nested/></version></project>".getBytes(StandardCharsets.UTF_8)
		));
		OutputStreamable contents = parsed.serializeWithVersion("2.0.0", null);
		try {
			contents.outputTo(new ByteArrayOutputStream());
			fail("Expected serialization error");
		} catch( IOException expected ) {
			assertTrue(expected.getCause() instanceof XMLStreamException);
		}
		
		POMXML valid = POMXML.from(new ByteArrayInputStream(pom().getBytes(StandardCharsets.UTF_8)));
		OutputStream failing = new OutputStream() {
			@Override public void write(int value) throws IOException {
				throw new IOException("Output failed");
			}
		};
		try {
			valid.serializeWithVersion("2.0.0", null).outputTo(failing);
			fail("Expected output error");
		} catch( IOException expected ) {
			assertEquals("Output failed", expected.getMessage());
		}
		
		class FailingOutputStream extends OutputStream {
			int count;
			boolean closed;
			
			@Override public void write(int value) throws IOException {
				if( ++count > 100 ) throw new IOException("Output failed after declaration");
			}
			
			@Override public void close() { closed = true; }
		}
		FailingOutputStream failingLater = new FailingOutputStream();
		try {
			valid.serializeWithVersion("2.0.0", null).outputTo(failingLater);
			fail("Expected output error during XML serialization");
		} catch( IOException expected ) {
			assertTrue(failingLater.count > 100);
			assertFalse(failingLater.closed);
		}
	}
	
	public void testSerializationFailureDoesNotReplaceEitherPom() throws Exception {
		String aggregate = "<project><version><nested/></version></project>";
		write("pom.xml", pom());
		write("pomAggregate.xml", aggregate);
		try {
			Main.run(directory, new String[] { "2.0.0" });
			fail("Expected serialization error");
		} catch( IOException expected ) {
			assertEquals(pom(), read("pom.xml"));
			assertEquals(aggregate, read("pomAggregate.xml"));
			try( Stream<Path> paths = Files.list(directory) ) {
				assertEquals(2, paths.count());
			}
		}
	}
	
	public void testProjectAndAggregateVersions() throws Exception {
		write("pom.xml", pom());
		write("pomAggregate.xml", aggregate("1.0.1-SNAPSHOT"));
		Main.run(directory, new String[] { "2.3.4" });
		POMXML main = Main.readPom(directory.resolve("pom.xml"));
		assertEquals("2.3.4", main.childText(main.root, "version", true));
		assertEquals("9.9.9", main.childText(main.child(main.root, "parent", true), "version", true));
		assertTrue(read("pom.xml").contains("<!-- keep -->"));
		POMXML aggregate = Main.readPom(directory.resolve("pomAggregate.xml"));
		assertEquals("2.3.4", aggregate.childText(aggregate.root, "version", true));
		int dependencies = aggregate.child(aggregate.root, "dependencies", true);
		assertEquals("2.3.4", aggregate.childText(aggregate.children(dependencies, "dependency").get(0), "version", true));
		assertEquals("3.0.0", aggregate.childText(aggregate.children(dependencies, "dependency").get(1), "version", true));
	}
	
	public void testAggregateProjectVersionExpressionIsRetained() throws Exception {
		write("pom.xml", pom());
		write("pomAggregate.xml", aggregate("${project.version}"));
		Main.run(directory, new String[] { "2.0.0" });
		assertTrue(read("pomAggregate.xml").contains("${project.version}"));
	}
	
	public void testXMLDeclarationAndNamespaces() throws Exception {
		write("pom.xml", "<?xml version='1.0' encoding='UTF-8' standalone='yes'?>"+
			"<p:project xmlns:p='http://maven.apache.org/POM/4.0.0' xmlns:x='urn:other'>"+
			"<x:version>unrelated</x:version><p:version> 1.0.0 </p:version>"+
			"<p:description>R&amp;D</p:description></p:project>");
		Main.run(directory, new String[] { "2.0.0" });
		POMXML parsed = Main.readPom(directory.resolve("pom.xml"));
		assertEquals("2.0.0", parsed.childText(parsed.root, "version", true));
		assertEquals("R&D", parsed.childText(parsed.root, "description", true));
		assertTrue(read("pom.xml").contains("standalone=\"yes\""));
		assertTrue(read("pom.xml").contains("unrelated"));
	}
	
	public void testInvalidAggregateDoesNotRewriteMainPom() throws Exception {
		write("pom.xml", pom());
		write("pomAggregate.xml", "<project><version>1");
		try {
			Main.run(directory, new String[] { "2.0.0" });
			fail("Expected XML error");
		} catch( XMLStreamException expected ) {
			assertEquals(pom(), read("pom.xml"));
		}
	}
	
	public void testRejectsDoctypeAndMissingProjectVersion() throws Exception {
		String[] invalid = {
			"<!DOCTYPE project [<!ENTITY x 'test'>]><project><version>&x;</version></project>",
			"<project><parent><version>1.0.0</version></parent></project>"
		};
		for( String xml : invalid ) {
			write("pom.xml", xml);
			try {
				Main.run(directory, new String[] { "2.0.0" });
				fail("Expected XML error");
			} catch( XMLStreamException expected ) {
				assertEquals(xml, read("pom.xml"));
			}
		}
	}
	
	public void testInvalidArgumentsDoNotChangeFiles() throws Exception {
		write("pom.xml", pom());
		String[][] invalid = {
			{ "-b", "1.0.3" }, { "-t", "1.0.0" }, { "1.0" },
			{ "--tag-prefix=x", "1.0.0" }, { "1.0.0", "2.0.0" }
		};
		for( String[] args : invalid ) {
			try {
				Main.run(directory, args);
				fail("Expected argument error");
			} catch( IllegalArgumentException expected ) {
				assertEquals(pom(), read("pom.xml"));
			}
		}
	}
	
	public void testHelpPrintsUsageAndExitsSuccessfully() throws Exception {
		write("pom.xml", pom());
		String java = Paths.get(System.getProperty("java.home"), "bin",
			File.separatorChar == '\\' ? "java.exe" : "java").toString();
		String classes = Paths.get(Main.class.getProtectionDomain().getCodeSource()
			.getLocation().toURI()).toString();
		Process process = new ProcessBuilder(java, "-cp", classes, Main.class.getName(),
			"-bct", "2.0.0", "--help")
			.directory(directory.toFile())
			.redirectOutput(directory.resolve("stdout").toFile())
			.redirectError(directory.resolve("stderr").toFile())
			.start();
		assertEquals(0, process.waitFor());
		String stdout = read("stdout");
		assertTrue(stdout.contains("Usage:"));
		assertTrue(stdout.contains("-b"));
		assertTrue(stdout.contains("-c"));
		assertTrue(stdout.contains("-t"));
		assertTrue(stdout.contains("--tag-prefix=PREFIX"));
		assertTrue(stdout.contains("--help"));
		assertEquals("", read("stderr"));
		assertEquals(pom(), read("pom.xml"));
	}
	
	public void testReleaseCommitTagAndSnapshotCommit() throws Exception {
		Main.git(directory, false, "init", "-b", "subtrees/example/master");
		Main.git(directory, false, "config", "user.name", "Test");
		Main.git(directory, false, "config", "user.email", "test@example.invalid");
		write("pom.xml", pom());
		write("pomAggregate.xml", aggregate("1.0.1-SNAPSHOT"));
		Main.git(directory, false, "add", "pom.xml", "pomAggregate.xml");
		Main.git(directory, false, "commit", "-m", "Initial");
		Main.run(directory, new String[] { "-bct", "2.3.4" });
		assertEquals("2.3.5-SNAPSHOT", projectVersion("pom.xml"));
		assertEquals("2.3.5-SNAPSHOT", projectVersion("pomAggregate.xml"));
		assertEquals("Bump version to 2.3.5-SNAPSHOT", Main.git(directory, true, "log", "-1", "--format=%s"));
		assertEquals("Bump version to 2.3.4", Main.git(directory, true, "log", "-1", "--format=%s", "subtrees/example/2.3.4"));
		assertEquals("", Main.git(directory, true, "status", "--porcelain"));
	}
	
	public void testExplicitTagPrefix() throws Exception {
		Main.git(directory, false, "init");
		Main.git(directory, false, "config", "user.name", "Test");
		Main.git(directory, false, "config", "user.email", "test@example.invalid");
		write("pom.xml", pom());
		Main.git(directory, false, "add", "pom.xml");
		Main.git(directory, false, "commit", "-m", "Initial");
		Main.run(directory, new String[] { "-ct", "--tag-prefix=releases/", "1.0.2" });
		assertEquals("releases/1.0.2", Main.git(directory, true, "tag", "--list"));
		String before = read("pom.xml");
		try {
			Main.run(directory, new String[] { "-ct", "--tag-prefix=releases/", "1.0.2" });
			fail("Expected existing tag error");
		} catch( IllegalArgumentException expected ) {
			assertEquals(before, read("pom.xml"));
		}
	}
}
