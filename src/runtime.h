/*
 * The glue every binding shares: one PHP object per native object, retained
 * while PHP holds it. Metal's concrete classes are private, so a box uses the
 * binding's declared PHP class rather than the Objective-C class chain.
 * An NSException becomes MetalException. No other extension's class is used:
 * a CGSize crosses as [width, height], a CGColorSpaceRef as its address and an
 * NSError as ['domain', 'code', 'localizedDescription'].
 */

#ifndef METAL_RUNTIME_H
#define METAL_RUNTIME_H

#ifdef HAVE_CONFIG_H
# include "config.h"
#endif

#include "php.h"
#include "zend_enum.h"
#include "zend_exceptions.h"
#include "zend_interfaces.h"
#include "php_metal.h"

#import <Foundation/Foundation.h>
#import <Metal/Metal.h>
#import <QuartzCore/CAMetalLayer.h>
#include <objc/runtime.h>
#include <stddef.h>

_Static_assert(sizeof(zend_long) >= sizeof(uintptr_t), "Metal addresses must fit in a PHP integer");
_Static_assert(sizeof(zend_long) >= sizeof(NSUInteger), "Metal sizes must fit in a PHP integer");

ZEND_BEGIN_MODULE_GLOBALS(metal)
	HashTable boxes;               /* native address => zend_object*, not refcounted */
ZEND_END_MODULE_GLOBALS(metal)

ZEND_EXTERN_MODULE_GLOBALS(metal)
#define METAL_G(v) ZEND_MODULE_GLOBALS_ACCESSOR(metal, v)

typedef struct {
	id ptr;                        /* retained, nil before boxing */
	zend_object std;
} metal_object;

static zend_always_inline metal_object *metal_object_from(zend_object *obj)
{
	return (metal_object *) ((char *) obj - offsetof(metal_object, std));
}

#define METAL_ID(zobj) (metal_object_from(zobj)->ptr)

extern zend_class_entry *metal_ce_MetalException;
extern zend_class_entry *metal_ce_MTLDevice;
extern zend_class_entry *metal_ce_MTLOrigin;
extern zend_class_entry *metal_ce_MTLSize;
extern zend_class_entry *metal_ce_MTLRegion;
extern zend_class_entry *metal_ce_MTLClearColor;
extern zend_class_entry *metal_ce_MTLViewport;
extern zend_class_entry *metal_ce_MTLScissorRect;
extern zend_class_entry *metal_ce_MTLPixelFormat;
extern zend_class_entry *metal_ce_MTLLoadAction;
extern zend_class_entry *metal_ce_MTLStoreAction;
extern zend_class_entry *metal_ce_MTLPrimitiveType;
extern zend_class_entry *metal_ce_MTLIndexType;
extern zend_class_entry *metal_ce_MTLTextureUsage;
extern zend_class_entry *metal_ce_MTLStorageMode;
extern zend_class_entry *metal_ce_MTLResourceOptions;
extern zend_class_entry *metal_ce_MTLTextureType;
extern zend_class_entry *metal_ce_MTLVertexFormat;
extern zend_class_entry *metal_ce_MTLVertexStepFunction;
extern zend_class_entry *metal_ce_MTLBlendFactor;
extern zend_class_entry *metal_ce_MTLBlendOperation;
extern zend_class_entry *metal_ce_MTLColorWriteMask;
extern zend_class_entry *metal_ce_MTLSamplerMinMagFilter;
extern zend_class_entry *metal_ce_MTLSamplerAddressMode;
extern zend_class_entry *metal_ce_MTLCompareFunction;
extern zend_class_entry *metal_ce_MTLStencilOperation;
extern zend_class_entry *metal_ce_MTLCullMode;
extern zend_class_entry *metal_ce_MTLWinding;
extern zend_class_entry *metal_ce_MTLCommandBufferStatus;
extern zend_class_entry *metal_ce_MTLTextureDescriptor;
extern zend_class_entry *metal_ce_MTLTexture;
extern zend_class_entry *metal_ce_MTLBuffer;
extern zend_class_entry *metal_ce_MTLSamplerDescriptor;
extern zend_class_entry *metal_ce_MTLSamplerState;
extern zend_class_entry *metal_ce_MTLCompileOptions;
extern zend_class_entry *metal_ce_MTLLibrary;
extern zend_class_entry *metal_ce_MTLFunction;
extern zend_class_entry *metal_ce_MTLVertexDescriptor;
extern zend_class_entry *metal_ce_MTLVertexAttributeDescriptorArray;
extern zend_class_entry *metal_ce_MTLVertexBufferLayoutDescriptorArray;
extern zend_class_entry *metal_ce_MTLVertexAttributeDescriptor;
extern zend_class_entry *metal_ce_MTLVertexBufferLayoutDescriptor;
extern zend_class_entry *metal_ce_MTLRenderPipelineDescriptor;
extern zend_class_entry *metal_ce_MTLRenderPipelineColorAttachmentDescriptorArray;
extern zend_class_entry *metal_ce_MTLRenderPipelineColorAttachmentDescriptor;
extern zend_class_entry *metal_ce_MTLRenderPipelineState;
extern zend_class_entry *metal_ce_MTLComputePipelineState;
extern zend_class_entry *metal_ce_MTLComputeCommandEncoder;
extern zend_class_entry *metal_ce_MTLStencilDescriptor;
extern zend_class_entry *metal_ce_MTLDepthStencilDescriptor;
extern zend_class_entry *metal_ce_MTLDepthStencilState;
extern zend_class_entry *metal_ce_MTLCommandQueue;
extern zend_class_entry *metal_ce_MTLCommandBuffer;
extern zend_class_entry *metal_ce_MTLRenderPassDescriptor;
extern zend_class_entry *metal_ce_MTLRenderPassColorAttachmentDescriptorArray;
extern zend_class_entry *metal_ce_MTLRenderPassColorAttachmentDescriptor;
extern zend_class_entry *metal_ce_MTLRenderPassDepthAttachmentDescriptor;
extern zend_class_entry *metal_ce_MTLRenderPassStencilAttachmentDescriptor;
extern zend_class_entry *metal_ce_MTLRenderCommandEncoder;
extern zend_class_entry *metal_ce_MTLBlitCommandEncoder;
extern zend_class_entry *metal_ce_CAMetalLayer;
extern zend_class_entry *metal_ce_CAMetalDrawable;
extern zend_class_entry *metal_ce_CAEDRMetadata;

/* Boxes obj as ce (the binding's declared type), or the PHP object already holding obj. nil → null. */
void metal_box(zval *rv, id obj, zend_class_entry *ce);
/* Boxes a +1 object (alloc/init, new…) without a second retain. */
void metal_box_owned(zval *rv, id obj, zend_class_entry *ce);
void metal_object_setup(zend_class_entry *ce);
void metal_throw_nsexception(NSException *exception);

/* An NSError as ['domain', 'code', 'localizedDescription']; nil → null. */
void metal_nserror_new(zval *rv, NSError *error);
/* A CGSize as [width, height]. */
void metal_cgsize_new(zval *rv, CGSize size);
/* [width, height] → CGSize; anything else is a ValueError naming arg_num (false). */
bool metal_cgsize_from(HashTable *array, uint32_t arg_num, CGSize *out);
/* An address checked to hold a CF object of type_id; 0 → NULL. A mismatch is a TypeError naming arg_num (false). */
bool metal_cf_from_address(zend_long address, CFTypeID type_id, uint32_t arg_num, CFTypeRef *out);
/* Writes the NSError an NSError** received into the by-reference PHP parameter, when one was given. */
void metal_nserror_out(zval *ref, NSError *error);
/* Copies a zend enum case's backing value, or the int given for an Enum|int parameter. */
zend_long metal_enum_or_long(zval *value);
void metal_return_enum(zval *rv, zend_class_entry *ce, zend_long value);

static zend_always_inline zend_long metal_enum_param(zend_object *case_obj, zend_long plain)
{
	zval value;

	if (case_obj != NULL) {
		ZVAL_OBJ(&value, case_obj);
	} else {
		ZVAL_LONG(&value, plain);
	}

	return metal_enum_or_long(&value);
}

/*
 * string|int bytes. A string shorter than need is a ValueError using short_format
 * (two %zu: need, given). Address 0 is a ValueError. Any other address is trusted.
 */
bool metal_resolve_bytes(zend_string *bytes, zend_long address, size_t need, uint32_t arg_num, const char *short_format, const void **out);
NSString *metal_nsstring(zend_string *str);

/*
 * The probe switch. A kept refusal site reads `if (!METAL_PROBE_OFF("<id>") && (<check>))`.
 * A build configured with --enable-metal-probes lets env METAL_PROBE_OFF=<id> turn that one
 * site off, so tests/Probes can show the crash the site prevents; any other build compiles
 * the switch out.
 */
#ifdef METAL_PROBES
bool metal_probe_off(const char *id);
# define METAL_PROBE_OFF(id) metal_probe_off(id)
#else
# define METAL_PROBE_OFF(id) 0
#endif

#define METAL_BEGIN @autoreleasepool { @try {
#define METAL_END } @catch (NSException *metal_exception) { metal_throw_nsexception(metal_exception); RETURN_THROWS(); } }

/* A handle class has no PHP constructor: alloc happens on the Metal side. */
#define METAL_REJECT_CONSTRUCT(cls) \
	ZEND_METHOD(cls, __construct) \
	{ \
		ZEND_PARSE_PARAMETERS_NONE(); \
		zend_throw_error(NULL, "%s cannot be constructed", #cls); \
	}

/* pointer() and fromPointer() for a handle class. */
#define METAL_POINTER_METHODS(cls) \
	ZEND_METHOD(cls, pointer) { ZEND_PARSE_PARAMETERS_NONE(); RETURN_LONG((zend_long) (uintptr_t) METAL_ID(Z_OBJ_P(ZEND_THIS))); } \
	ZEND_METHOD(cls, fromPointer) { metal_from_pointer(INTERNAL_FUNCTION_PARAM_PASSTHRU); }

void metal_from_pointer(INTERNAL_FUNCTION_PARAMETERS);

MTLOrigin metal_origin_from(zend_object *object);
MTLSize metal_size_from(zend_object *object);
MTLRegion metal_region_from(zend_object *object);
MTLClearColor metal_clear_color_from(zend_object *object);
MTLViewport metal_viewport_from(zend_object *object);
MTLScissorRect metal_scissor_from(zend_object *object);
void metal_region_new(zval *rv, MTLRegion region);
void metal_clear_color_new(zval *rv, MTLClearColor color);

/* Class registration, one per stub, called from MINIT. */
void metal_register_MTLDevice(void);
void metal_register_MTLTypes(void);
void metal_register_MTLResource(void);
void metal_register_MTLPipeline(void);
void metal_register_MTLCommand(void);
void metal_register_CAMetalLayer(void);

#endif
