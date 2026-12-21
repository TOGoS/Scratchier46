package net.nuke24.s46.c15010;

import java.io.FilterInputStream;
import java.io.FilterOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.nio.charset.StandardCharsets;
import java.util.ArrayList;
import java.util.Collections;
import java.util.List;
import javax.xml.stream.XMLEventReader;
import javax.xml.stream.XMLEventWriter;
import javax.xml.stream.XMLInputFactory;
import javax.xml.stream.XMLOutputFactory;
import javax.xml.stream.XMLStreamConstants;
import javax.xml.stream.XMLStreamException;
import javax.xml.stream.XMLEventFactory;
import javax.xml.stream.events.StartElement;
import javax.xml.stream.events.StartDocument;
import javax.xml.stream.events.XMLEvent;

/** A parsed POM and the project coordinates needed to identify dependencies. */
final class POMXML {
	static final String POM_NAMESPACE = "http://maven.apache.org/POM/4.0.0";
	
	static final class Coordinates {
		final String groupId;
		final String artifactId;
		
		Coordinates(String groupId, String artifactId) {
			this.groupId = groupId;
			this.artifactId = artifactId;
		}
	}
	
	/** Parses the stream without closing it; the caller retains ownership. */
	static POMXML from(InputStream in) throws XMLStreamException {
		XMLInputFactory factory = XMLInputFactory.newFactory();
		factory.setProperty(XMLInputFactory.SUPPORT_DTD, false);
		factory.setProperty("javax.xml.stream.isSupportingExternalEntities", false);
		List<XMLEvent> events = new ArrayList<XMLEvent>();
		// Some StAX parsers close their input automatically at end-of-file.
		InputStream nonClosingInput = new FilterInputStream(in) {
			@Override public void close() { }
		};
		XMLEventReader reader = factory.createXMLEventReader(nonClosingInput);
		try {
			while( reader.hasNext() ) {
				XMLEvent event = reader.nextEvent();
				if( event.getEventType() == XMLStreamConstants.DTD ) {
					throw new XMLStreamException("DOCTYPE is not supported", event.getLocation());
				}
				events.add(event);
			}
		} finally {
			reader.close();
		}
		int foundRoot = -1;
		for( int i=0; i<events.size(); ++i ) {
			if( events.get(i).isStartElement() ) { foundRoot = i; break; }
		}
		if( foundRoot < 0 ) throw new XMLStreamException("Missing project element");
		StartElement start = events.get(foundRoot).asStartElement();
		String namespace = start.getName().getNamespaceURI();
		if( !"project".equals(start.getName().getLocalPart()) ||
			!(namespace.isEmpty() || POM_NAMESPACE.equals(namespace)) ) {
			throw new XMLStreamException("Not a Maven project");
		}
		return new POMXML(events, namespace, foundRoot);
	}
	
	final List<XMLEvent> events;
	final String namespace;
	final int root;
	
	POMXML(List<XMLEvent> events, String namespace, int root) {
		this.events = Collections.unmodifiableList(new ArrayList<XMLEvent>(events));
		this.namespace = namespace;
		this.root = root;
	}
	
	boolean isElement(int index, String localName) {
		XMLEvent event = events.get(index);
		return event.isStartElement() &&
			namespace.equals(event.asStartElement().getName().getNamespaceURI()) &&
			localName.equals(event.asStartElement().getName().getLocalPart());
	}
	
	int endOf(int start) throws XMLStreamException {
		int depth = 0;
		for( int i=start; i<events.size(); ++i ) {
			XMLEvent event = events.get(i);
			if( event.isStartElement() ) ++depth;
			if( event.isEndElement() && --depth == 0 ) return i;
		}
		throw new XMLStreamException("Unclosed element");
	}
	
	List<Integer> children(int parent, String localName) throws XMLStreamException {
		List<Integer> matches = new ArrayList<Integer>();
		int end = endOf(parent);
		for( int i=parent+1; i<end; ++i ) {
			if( events.get(i).isStartElement() ) {
				if( isElement(i, localName) ) matches.add(i);
				i = endOf(i);
			}
		}
		return matches;
	}
	
	int child(int parent, String localName, boolean required) throws XMLStreamException {
		List<Integer> matches = children(parent, localName);
		if( matches.size() > 1 || (required && matches.isEmpty()) ) {
			throw new XMLStreamException("Expected "+(required ? "one " : "at most one ")+
				localName+" element");
		}
		return matches.isEmpty() ? -1 : matches.get(0);
	}
	
	String text(int element) throws XMLStreamException {
		StringBuilder text = new StringBuilder();
		int end = endOf(element);
		for( int i=element+1; i<end; ++i ) {
			XMLEvent event = events.get(i);
			if( !event.isCharacters() ) {
				throw new XMLStreamException("Expected plain text in "+
					events.get(element).asStartElement().getName(), event.getLocation());
			}
			text.append(event.asCharacters().getData());
		}
		return text.toString();
	}
	
	String childText(int parent, String name, boolean required) throws XMLStreamException {
		int index = child(parent, name, required);
		return index < 0 ? null : text(index).trim();
	}
	
	Coordinates coordinates() throws XMLStreamException {
		String groupId = childText(root, "groupId", false);
		if( groupId == null ) {
			int parent = child(root, "parent", true);
			groupId = childText(parent, "groupId", true);
		}
		String artifactId = childText(root, "artifactId", true);
		if( groupId.isEmpty() || artifactId.isEmpty() ||
			groupId.contains("${") || artifactId.contains("${") ) {
			throw new XMLStreamException("Project coordinates must be literal and non-empty");
		}
		return new Coordinates(groupId, artifactId);
	}
	
	void writeWithVersion(OutputStream output, String version, List<Integer> replacements)
	throws IOException, XMLStreamException {
		// The JDK's StAX writer otherwise drops the standalone declaration.
		StartDocument document = (StartDocument)events.get(0);
		String xmlVersion = document.getVersion() == null ? "1.0" : document.getVersion();
		String declaration = "<?xml version=\""+xmlVersion+"\" encoding=\"UTF-8\""+
			(document.standaloneSet() ? " standalone=\""+(document.isStandalone() ? "yes" : "no")+"\"" : "")+
			"?>";
		byte[] declarationBytes = declaration.getBytes(StandardCharsets.UTF_8);
		output.write(declarationBytes, 0, declarationBytes.length);
		OutputStream nonClosingOutput = new FilterOutputStream(output) {
			@Override public void write(byte[] bytes, int offset, int length) throws IOException {
				out.write(bytes, offset, length);
			}
			@Override public void close() throws IOException { flush(); }
		};
		XMLEventWriter writer = XMLOutputFactory.newFactory().createXMLEventWriter(nonClosingOutput, "UTF-8");
		XMLEventFactory eventFactory = XMLEventFactory.newFactory();
		try {
			for( int i=0; i<events.size(); ++i ) {
				XMLEvent event = events.get(i);
				if( event.isStartDocument() ) {
					continue;
				} else if( replacements.contains(i) ) {
					String oldText = text(i);
					int first = 0, last = oldText.length();
					while( first < last && Character.isWhitespace(oldText.charAt(first)) ) ++first;
					while( last > first && Character.isWhitespace(oldText.charAt(last-1)) ) --last;
					writer.add(event);
					writer.add(eventFactory.createCharacters(
						oldText.substring(0, first)+version+oldText.substring(last)
					));
					i = endOf(i);
					writer.add(events.get(i));
				} else {
					writer.add(event);
				}
			}
			writer.flush();
		} finally {
			writer.close();
		}
	}
	
	OutputStreamable serializeWithVersion(String version, Coordinates dependency) throws XMLStreamException {
		List<Integer> replacements = new ArrayList<Integer>();
		replacements.add(child(root, "version", true));
		if( dependency != null ) {
			for( int dependencies : children(root, "dependencies") ) {
				for( int item : children(dependencies, "dependency") ) {
					String groupId = childText(item, "groupId", false);
					String artifactId = childText(item, "artifactId", false);
					if( dependency.groupId.equals(groupId) && dependency.artifactId.equals(artifactId) ) {
						int dependencyVersion = child(item, "version", true);
						if( !"${project.version}".equals(text(dependencyVersion).trim()) ) {
							replacements.add(dependencyVersion);
						}
					}
				}
			}
		}
		return output -> {
			try {
				writeWithVersion(output, version, replacements);
			} catch( XMLStreamException e ) {
				throw new IOException("Failed to serialize POM XML: "+e.getMessage(), e);
			}
		};
	}
}
